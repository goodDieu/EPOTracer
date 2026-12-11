<?php

namespace App\Actions\ListeOfficielle;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutCompte;
use App\Enums\StatutImport;
use App\Exceptions\ApiException;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\ImportEtudiants;
use App\Models\Institut;
use App\Models\Utilisateur;
use App\Notifications\CompteActive;
use App\Services\JournalAuditService;
use App\Services\ListeOfficielle\AnalyseurImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enregistre les lignes nouvelles d'un import analysé, crée les instituts, départements et classes
 * manquants, et active les étudiants qui attendaient déjà leur activation.
 */
class ConfirmerImport
{
    /** @var array<string, string> */
    private array $codesUtilises = [];

    public function __construct(
        private readonly AnalyseurImport $analyseur,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * @return array{ajoutes: int, ignores: int, comptes_actives: int, departements_crees: int, filieres_creees: int, classes_creees: int}
     */
    public function __invoke(ImportEtudiants $import, Utilisateur $admin): array
    {
        if ($import->statut !== StatutImport::Analyse) {
            throw new ApiException('Cet import a déjà été confirmé ou annulé.', CodeErreur::Conflit, 409);
        }

        $bilan = DB::transaction(function () use ($import): array {
            $bilan = ['ajoutes' => 0, 'ignores' => 0, 'comptes_actives' => 0, 'departements_crees' => 0, 'filieres_creees' => 0, 'classes_creees' => 0];
            $comptes = [];

            foreach ($import->lignes as $ligne) {
                if ($ligne['statut'] !== AnalyseurImport::NOUVEAU
                    || EtudiantAutorise::where('ine', $ligne['ine'])->orWhere('email', $ligne['email'])->exists()) {
                    $bilan['ignores']++;

                    continue;
                }

                $institut = $ligne['institut'] !== '' ? $this->institut((string) $ligne['institut']) : null;
                $departement = $this->departement((string) $ligne['departement'], $institut, $bilan);
                $filiere = ($ligne['filiere'] ?? '') !== '' ? $this->filiere((string) $ligne['filiere'], $departement, $bilan) : null;
                $classe = $filiere !== null && $ligne['classe'] !== '' ? $this->classe((string) $ligne['classe'], $filiere, $bilan) : null;

                $autorise = EtudiantAutorise::create([
                    'ine' => $ligne['ine'],
                    'email' => $ligne['email'],
                    'institut_id' => $institut?->id,
                    'departement_id' => $departement->id,
                    'filiere_id' => $filiere?->id,
                    'classe_id' => $classe?->id,
                ]);
                $bilan['ajoutes']++;

                $compte = $this->activerCompteEnAttente($autorise);
                if ($compte !== null) {
                    $comptes[] = $compte;
                    $bilan['comptes_actives']++;
                }
            }

            $import->forceFill(['statut' => StatutImport::Confirme, 'confirme_le' => now()])->save();

            return [...$bilan, 'comptes' => $comptes];
        });

        /** @var list<Utilisateur> $comptes */
        $comptes = $bilan['comptes'];
        $bilan = [
            'ajoutes' => (int) $bilan['ajoutes'],
            'ignores' => (int) $bilan['ignores'],
            'comptes_actives' => (int) $bilan['comptes_actives'],
            'departements_crees' => (int) $bilan['departements_crees'],
            'filieres_creees' => (int) $bilan['filieres_creees'],
            'classes_creees' => (int) $bilan['classes_creees'],
        ];

        $this->journal->enregistrer(ActionAudit::ImportListeEtudiants, $admin, $import, sujetLibelle: 'Fichier · '.$import->nom_fichier, apres: $bilan);
        foreach ($comptes as $compte) {
            $this->journal->enregistrer(ActionAudit::ActivationAutomatique, $admin, $compte,
                avant: ['statut' => StatutCompte::EnAttenteActivation->value], apres: ['statut' => StatutCompte::Actif->value]);
            $compte->notify(new CompteActive);
        }

        return $bilan;
    }

    private function institut(string $nom): Institut
    {
        $cle = $this->analyseur->cle($nom);
        $existant = Institut::all()->first(fn (Institut $i): bool => in_array($cle, [$this->analyseur->cle($i->nom), $this->analyseur->cle($i->code)], true));

        return $existant ?? Institut::create(['nom' => $nom, 'code' => $this->code($nom, 'instituts')]);
    }

    /**
     * @param  array<string, int>  $bilan
     */
    private function departement(string $nom, ?Institut $institut, array &$bilan): Departement
    {
        $cle = $this->analyseur->cle($nom);
        $existant = Departement::all()->first(fn (Departement $d): bool => in_array($cle, [$this->analyseur->cle($d->nom), $this->analyseur->cle($d->code)], true));
        if ($existant !== null) {
            return $existant;
        }

        $bilan['departements_crees']++;

        return Departement::create(['nom' => $nom, 'code' => $this->code($nom, 'departements'), 'institut_id' => $institut?->id]);
    }

    /**
     * @param  array<string, int>  $bilan
     */
    private function filiere(string $nom, Departement $departement, array &$bilan): Filiere
    {
        $cle = $this->analyseur->cle($nom);
        $existante = Filiere::where('departement_id', $departement->id)->get()->first(fn (Filiere $f): bool => $this->analyseur->cle($f->nom) === $cle);
        if ($existante !== null) {
            return $existante;
        }
        $bilan['filieres_creees']++;

        return Filiere::create(['nom' => $nom, 'departement_id' => $departement->id]);
    }

    /**
     * Classe recherchée dans sa filière (le nom n'est unique que dans la filière).
     *
     * @param  array<string, int>  $bilan
     */
    private function classe(string $nom, Filiere $filiere, array &$bilan): Classe
    {
        $cle = $this->analyseur->cle($nom);
        $existante = Classe::where('filiere_id', $filiere->id)->get()->first(fn (Classe $c): bool => $this->analyseur->cle($c->nom) === $cle);
        if ($existante !== null) {
            return $existante;
        }
        $bilan['classes_creees']++;

        return Classe::create(['nom' => $nom, 'departement_id' => $filiere->departement_id, 'filiere_id' => $filiere->id]);
    }

    /** Code court unique tiré des initiales (« Génie Logiciel » → « GL », « GL2 »…). */
    private function code(string $nom, string $table): string
    {
        $mots = preg_split('/[\s\-\']+/', Str::ascii($nom)) ?: [];
        $initiales = Str::upper(implode('', array_map(fn (string $m): string => mb_substr($m, 0, 1), array_filter($mots, fn ($m) => mb_strlen($m) > 2))));
        $base = Str::limit($initiales !== '' ? $initiales : Str::upper(Str::ascii(mb_substr($nom, 0, 6))), 16, '');
        $code = $base;
        for ($i = 2; DB::table($table)->where('code', $code)->exists() || isset($this->codesUtilises[$table.$code]); $i++) {
            $code = $base.$i;
        }
        $this->codesUtilises[$table.$code] = $code;

        return $code;
    }

    /** Un étudiant inscrit avant l'import (compte en attente) est activé s'il correspond à la ligne ajoutée. */
    private function activerCompteEnAttente(EtudiantAutorise $autorise): ?Utilisateur
    {
        $etudiant = Etudiant::where('ine', $autorise->ine)->first();
        $compte = $etudiant ? Utilisateur::find($etudiant->utilisateur_id) : null;

        if ($etudiant === null || $compte === null || $compte->email !== $autorise->email) {
            return null;
        }

        $autorise->forceFill(['utilisateur_id' => $compte->id, 'inscrit_le' => now()])->save();
        $etudiant->forceFill([
            'departement_id' => $autorise->departement_id,
            'classe_id' => $autorise->classe_id,
            'filiere_id' => $autorise->filiere_id,
        ])->save();

        if ($compte->statut !== StatutCompte::EnAttenteActivation) {
            return null;
        }

        $compte->forceFill(['statut' => StatutCompte::Actif])->save();

        return $compte;
    }
}
