<?php

namespace App\Actions\Laboratoire;

use App\Actions\Concerns\Refus;
use App\Enums\ActionAudit;
use App\Enums\DecisionDefaut;
use App\Enums\EtatComposant;
use App\Enums\ModeSuivi;
use App\Enums\OrigineComposant;
use App\Enums\ProprieteComposant;
use App\Enums\StatutAffectation;
use App\Enums\StatutDefaut;
use App\Enums\StatutInventaire;
use App\Enums\StatutReservation;
use App\Enums\TypeEmplacement;
use App\Enums\TypeMouvement;
use App\Models\Affectation;
use App\Models\CategorieComposant;
use App\Models\Composant;
use App\Models\Defaut;
use App\Models\Emplacement;
use App\Models\Inventaire;
use App\Models\LigneInventaire;
use App\Models\Lot;
use App\Models\ModeleComposant;
use App\Models\MouvementStock;
use App\Models\Reservation;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Catalogue et stock d'un laboratoire : emplacements, catégories, modèles, composants suivis à l'unité,
 * lots de consommables, défauts et inventaires physiques. Les écritures concurrentes verrouillent les lignes concernées.
 */
class GestionStock
{
    use Refus;

    public function __construct(private readonly JournalAuditService $journal) {}

    // ----- Catalogue -----

    public function creerEmplacement(string $laboratoireId, string $nom, TypeEmplacement $type, ?string $description, Utilisateur $auteur): Emplacement
    {
        if (Emplacement::where('laboratoire_id', $laboratoireId)->whereRaw('lower(nom) = ?', [mb_strtolower($nom)])->exists()) {
            throw $this->invalide('Un emplacement porte déjà ce nom dans ce laboratoire.');
        }
        $emplacement = Emplacement::create(['laboratoire_id' => $laboratoireId, 'nom' => $nom, 'type' => $type, 'description' => $description]);
        $this->journal->enregistrer(ActionAudit::CreationEmplacement, $auteur, $emplacement);

        return $emplacement;
    }

    /** @param array{libelle?: string, description?: string|null, parent_id?: string|null} $donnees */
    public function enregistrerCategorie(?CategorieComposant $categorie, array $donnees, Utilisateur $auteur): CategorieComposant
    {
        return DB::transaction(function () use ($categorie, $donnees, $auteur): CategorieComposant {
            $parentId = array_key_exists('parent_id', $donnees) ? $donnees['parent_id'] : $categorie?->parent_id;
            if ($parentId !== null) {
                $this->verifierParent($categorie?->id, $parentId);
            }
            $libelle = $donnees['libelle'] ?? $categorie->libelle ?? '';
            $doublon = CategorieComposant::whereRaw('lower(libelle) = ?', [mb_strtolower($libelle)])
                ->where(fn ($q) => $parentId === null ? $q->whereNull('parent_id') : $q->where('parent_id', $parentId))
                ->when($categorie !== null, fn ($q) => $q->whereKeyNot($categorie->id))->exists();
            if ($doublon) {
                throw $this->invalide('Une catégorie porte déjà ce libellé à ce niveau.');
            }
            $categorie ??= new CategorieComposant(['actif' => true]);
            $categorie->fill([...$donnees, 'parent_id' => $parentId, 'libelle' => $libelle])->save();
            $this->journal->enregistrer(ActionAudit::ModificationCatalogue, $auteur, $categorie);

            return $categorie;
        });
    }

    private function verifierParent(?string $categorieId, string $parentId): void
    {
        if ($parentId === $categorieId) {
            throw $this->invalide('Une catégorie ne peut pas être son propre parent.');
        }
        $vus = [];
        $courant = $parentId;
        while ($courant !== null) {
            if (isset($vus[$courant]) || $courant === $categorieId) {
                throw $this->invalide('Une catégorie ne peut pas être placée sous l\'une de ses sous-catégories.');
            }
            $vus[$courant] = true;
            $parent = CategorieComposant::query()->lockForUpdate()->find($courant);
            if ($parent === null || ! $parent->actif) {
                throw $this->invalide('La catégorie parente doit exister et être active.');
            }
            $courant = $parent->parent_id;
        }
    }

    public function desactiverCategorie(CategorieComposant $categorie, Utilisateur $auteur): void
    {
        DB::transaction(function () use ($categorie, $auteur): void {
            $categorie = CategorieComposant::query()->lockForUpdate()->findOrFail($categorie->id);
            if (CategorieComposant::where('parent_id', $categorie->id)->where('actif', true)->exists()
                || ModeleComposant::where('categorie_id', $categorie->id)->where('actif', true)->exists()) {
                throw $this->conflit('Désactivez d\'abord les sous-catégories et les modèles de cette catégorie.');
            }
            $categorie->forceFill(['actif' => false])->save();
            $this->journal->enregistrer(ActionAudit::ModificationCatalogue, $auteur, $categorie, apres: ['actif' => false]);
        });
    }

    /** @param array<string, mixed> $donnees */
    public function enregistrerModele(?ModeleComposant $modele, array $donnees, Utilisateur $auteur): ModeleComposant
    {
        return DB::transaction(function () use ($modele, $donnees, $auteur): ModeleComposant {
            $categorieId = (string) ($donnees['categorie_id'] ?? $modele?->categorie_id);
            $categorie = CategorieComposant::query()->lockForUpdate()->find($categorieId);
            if ($categorie === null || ! $categorie->actif) {
                throw $this->invalide('Le modèle doit appartenir à une catégorie active.');
            }
            if ($modele !== null && isset($donnees['mode_suivi']) && $donnees['mode_suivi'] !== $modele->mode_suivi->value
                && ($modele->composants()->exists() || $modele->lots()->exists())) {
                throw $this->conflit('Le mode de suivi ne peut plus changer : du stock existe pour ce modèle.');
            }
            $modele ??= new ModeleComposant(['actif' => true]);
            $modele->fill($donnees)->save();
            $this->journal->enregistrer(ActionAudit::ModificationCatalogue, $auteur, $modele);

            return $modele;
        });
    }

    public function desactiverModele(ModeleComposant $modele, Utilisateur $auteur): void
    {
        $modele->forceFill(['actif' => false])->save();
        $this->journal->enregistrer(ActionAudit::ModificationCatalogue, $auteur, $modele, apres: ['actif' => false]);
    }

    // ----- Composants et lots -----

    /** @param array{modele_id: string, emplacement_id: string, identifiant?: string|null, origine?: string|null, date_acquisition?: string|null} $donnees */
    public function enregistrerComposant(array $donnees, Utilisateur $auteur): Composant
    {
        return DB::transaction(function () use ($donnees, $auteur): Composant {
            $modele = $this->modeleActif($donnees['modele_id'], ModeSuivi::Unitaire);
            $composant = Composant::create([
                'modele_id' => $modele->id,
                'emplacement_id' => $donnees['emplacement_id'],
                'identifiant' => $donnees['identifiant'] ?? $this->nouvelIdentifiant(),
                'etat' => EtatComposant::Disponible,
                'propriete' => ProprieteComposant::Ecole,
                'origine' => OrigineComposant::tryFrom((string) ($donnees['origine'] ?? '')) ?? OrigineComposant::Inventaire,
                'date_acquisition' => $donnees['date_acquisition'] ?? null,
            ]);
            $this->journal->enregistrer(ActionAudit::EntreeStock, $auteur, $composant->load('modele'));

            return $composant;
        });
    }

    /**
     * Import CSV (colonnes : modele, emplacement, identifiant, origine, date_acquisition) : tout ou rien.
     *
     * @param  list<array{modele_id: string, emplacement_id: string, identifiant: string|null, origine: string|null, date_acquisition: string|null}>  $lignes
     */
    public function importerComposants(array $lignes, Utilisateur $auteur): int
    {
        return DB::transaction(function () use ($lignes, $auteur): int {
            $identifiants = array_filter(array_column($lignes, 'identifiant'));
            if (count($identifiants) !== count(array_unique($identifiants))) {
                throw $this->invalide('Le fichier contient des identifiants en double.');
            }
            if ($identifiants !== [] && Composant::whereIn('identifiant', $identifiants)->exists()) {
                throw $this->invalide('Un ou plusieurs identifiants existent déjà dans l\'inventaire.');
            }
            foreach ($lignes as $ligne) {
                $this->modeleActif($ligne['modele_id'], ModeSuivi::Unitaire);
                Composant::create([
                    'modele_id' => $ligne['modele_id'],
                    'emplacement_id' => $ligne['emplacement_id'],
                    'identifiant' => $ligne['identifiant'] ?: $this->nouvelIdentifiant(),
                    'etat' => EtatComposant::Disponible,
                    'propriete' => ProprieteComposant::Ecole,
                    'origine' => OrigineComposant::tryFrom((string) $ligne['origine']) ?? OrigineComposant::Inventaire,
                    'date_acquisition' => $ligne['date_acquisition'] ?: null,
                ]);
            }
            $this->journal->enregistrer(ActionAudit::ImportComposants, $auteur, null, count($lignes).' composant(s)');

            return count($lignes);
        });
    }

    public function deplacer(Composant $composant, Emplacement $destination, Utilisateur $auteur): Composant
    {
        return DB::transaction(function () use ($composant, $destination, $auteur): Composant {
            $composant = Composant::query()->lockForUpdate()->findOrFail($composant->id);
            if ($composant->etat !== EtatComposant::Disponible && $composant->etat !== EtatComposant::HorsService) {
                throw $this->conflit('Seul un composant disponible ou hors service peut être déplacé.');
            }
            $composant->forceFill(['emplacement_id' => $destination->id])->save();
            $this->journal->enregistrer(ActionAudit::DeplacementComposant, $auteur, $composant->load('modele'), apres: ['emplacement' => $destination->nom]);

            return $composant;
        });
    }

    public function retirer(Composant $composant, string $motif, Utilisateur $auteur): Composant
    {
        return DB::transaction(function () use ($composant, $motif, $auteur): Composant {
            $composant = Composant::query()->lockForUpdate()->findOrFail($composant->id);
            if (! in_array($composant->etat, [EtatComposant::Disponible, EtatComposant::HorsService], true)) {
                throw $this->conflit('Seul un composant disponible ou hors service peut être retiré du stock.');
            }
            $composant->forceFill(['etat' => EtatComposant::Sorti, 'motif_hors_service' => $motif])->save();
            $this->journal->enregistrer(ActionAudit::SortieComposant, $auteur, $composant->load('modele'), apres: ['motif' => $motif]);

            return $composant;
        });
    }

    public function mettreHorsService(Composant $composant, string $motif, Utilisateur $auteur): Composant
    {
        return DB::transaction(function () use ($composant, $motif, $auteur): Composant {
            $composant = Composant::query()->lockForUpdate()->findOrFail($composant->id);
            if ($composant->etat !== EtatComposant::Disponible) {
                throw $this->conflit('Seul un composant disponible peut être mis hors service (les autres passent par un défaut ou la restitution).');
            }
            $composant->forceFill(['etat' => EtatComposant::HorsService, 'motif_hors_service' => $motif])->save();
            $this->journal->enregistrer(ActionAudit::HorsService, $auteur, $composant->load('modele'), apres: ['motif' => $motif]);

            return $composant;
        });
    }

    public function compterImpression(Composant $composant, Utilisateur $auteur): void
    {
        Composant::whereKey($composant->id)->update(['impressions_etiquette' => DB::raw('impressions_etiquette + 1'), 'etiquette_imprimee_le' => now()]);
        $this->journal->enregistrer(ActionAudit::ImpressionEtiquette, $auteur, $composant);
    }

    /** Entrée de consommables : crée le lot ou augmente sa quantité. */
    public function entreeLot(string $modeleId, string $emplacementId, int $quantite, ?string $motif, Utilisateur $auteur, ?string $projetId = null): Lot
    {
        return DB::transaction(function () use ($modeleId, $emplacementId, $quantite, $motif, $auteur, $projetId): Lot {
            $this->modeleActif($modeleId, ModeSuivi::ParLot);
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['lot:'.$modeleId.':'.$emplacementId]);
            $lot = Lot::query()->where('modele_id', $modeleId)->where('emplacement_id', $emplacementId)->lockForUpdate()->first()
                ?? Lot::create(['modele_id' => $modeleId, 'emplacement_id' => $emplacementId, 'quantite_totale' => 0, 'quantite_reservee' => 0]);
            $lot->forceFill(['quantite_totale' => $lot->quantite_totale + $quantite])->save();
            $this->mouvement($lot, TypeMouvement::Entree, $quantite, $motif, $auteur, $projetId);
            $this->journal->enregistrer(ActionAudit::EntreeStock, $auteur, $lot->load('modele'), apres: ['quantite' => $quantite]);

            return $lot;
        });
    }

    public function ajusterLot(Lot $lot, int $delta, string $motif, Utilisateur $auteur): Lot
    {
        return DB::transaction(function () use ($lot, $delta, $motif, $auteur): Lot {
            $lot = Lot::query()->lockForUpdate()->findOrFail($lot->id);
            $total = $lot->quantite_totale + $delta;
            if ($total < 0 || $total < $lot->quantite_reservee) {
                throw $this->conflit('L\'ajustement ne peut pas descendre sous la quantité réservée ('.$lot->quantite_reservee.').');
            }
            $avant = $lot->quantite_totale;
            $lot->forceFill(['quantite_totale' => $total])->save();
            $this->mouvement($lot, TypeMouvement::Ajustement, $delta, $motif, $auteur);
            $this->journal->enregistrer(ActionAudit::AjustementLot, $auteur, $lot->load('modele'), avant: ['quantite' => $avant], apres: ['quantite' => $total, 'motif' => $motif]);

            return $lot;
        });
    }

    public function mouvement(Lot $lot, TypeMouvement $type, int $quantite, ?string $motif, ?Utilisateur $auteur, ?string $projetId = null): void
    {
        MouvementStock::create(['lot_id' => $lot->id, 'projet_id' => $projetId, 'utilisateur_id' => $auteur?->id, 'type' => $type, 'quantite' => $quantite, 'motif' => $motif]);
    }

    public function modeleActif(string $modeleId, ModeSuivi $mode): ModeleComposant
    {
        $modele = ModeleComposant::with('categorie')->lockForUpdate()->find($modeleId);
        if ($modele === null || ! $modele->actif || ! $modele->categorie->actif) {
            throw $this->invalide('Le modèle choisi est inactif ou introuvable.');
        }
        if ($modele->mode_suivi !== $mode) {
            throw $this->invalide($mode === ModeSuivi::Unitaire
                ? 'Ce modèle est suivi par lot : enregistrez une entrée de consommables.'
                : 'Ce modèle est suivi à l\'unité : enregistrez des composants individuels.');
        }

        return $modele;
    }

    public function nouvelIdentifiant(): string
    {
        do {
            $identifiant = 'EPO-'.now()->format('y').'-'.Str::upper(Str::random(6));
        } while (Composant::where('identifiant', $identifiant)->exists());

        return $identifiant;
    }

    // ----- Défauts -----

    public function signalerDefaut(Composant $composant, string $description, Utilisateur $etudiant): Defaut
    {
        $affectation = Affectation::with('projet.equipe.membres', 'projet.laboratoire.responsables')->where('composant_id', $composant->id)
            ->where('statut', StatutAffectation::EnCours)->first();
        if ($affectation === null || ! $affectation->projet->equipe->aPourMembre($etudiant)) {
            throw $this->interdit('Ce composant n\'est pas remis à votre équipe.');
        }
        if (Defaut::where('composant_id', $composant->id)->where('statut', StatutDefaut::Ouvert)->exists()) {
            throw $this->conflit('Un défaut est déjà signalé sur ce composant.');
        }
        $defaut = Defaut::create(['composant_id' => $composant->id, 'etudiant_id' => $etudiant->id, 'affectation_id' => $affectation->id,
            'description' => $description, 'statut' => StatutDefaut::Ouvert]);
        $this->journal->enregistrer(ActionAudit::SignalementDefaut, $etudiant, $defaut->load('composant'));
        $responsables = $affectation->projet->laboratoire->responsables ?? collect();
        Notification::send($responsables, new Alerte('Défaut signalé', $etudiant->nom_complet.' signale un défaut sur '.$composant->identifiant.'.', '/inventaire?onglet=defauts', 'triangle-alert', 'action'));

        return $defaut;
    }

    public function deciderDefaut(Defaut $defaut, DecisionDefaut $decision, ?string $commentaire, Utilisateur $responsable): Defaut
    {
        return DB::transaction(function () use ($defaut, $decision, $commentaire, $responsable): Defaut {
            $defaut = Defaut::query()->lockForUpdate()->findOrFail($defaut->id);
            if ($defaut->statut !== StatutDefaut::Ouvert) {
                throw $this->conflit('Ce défaut a déjà été traité.');
            }
            $composant = Composant::query()->lockForUpdate()->findOrFail($defaut->composant_id);
            if ($decision === DecisionDefaut::HorsService) {
                Affectation::where('composant_id', $composant->id)->where('statut', StatutAffectation::EnCours)
                    ->update(['statut' => StatutAffectation::Cloturee, 'restitue_le' => now()]);
                $composant->forceFill(['etat' => EtatComposant::HorsService, 'motif_hors_service' => $defaut->description])->save();
            }
            $defaut->forceFill(['statut' => StatutDefaut::Traite, 'decision' => $decision, 'commentaire' => $commentaire, 'responsable_id' => $responsable->id, 'traite_le' => now()])->save();
            $this->journal->enregistrer(ActionAudit::DecisionDefaut, $responsable, $defaut->load('composant'), apres: ['decision' => $decision->libelle()]);
            $defaut->etudiant->notify(new Alerte('Défaut traité', 'Le défaut signalé sur '.$composant->identifiant.' : '.mb_lcfirst($decision->libelle()).'.', '/materiel', 'wrench'));

            return $defaut;
        });
    }

    // ----- Inventaire physique -----

    public function demarrerInventaire(string $laboratoireId, Utilisateur $responsable): Inventaire
    {
        return DB::transaction(function () use ($laboratoireId, $responsable): Inventaire {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['inventaire:'.$laboratoireId]);
            if (Inventaire::where('laboratoire_id', $laboratoireId)->where('statut', StatutInventaire::EnCours)->exists()) {
                throw $this->conflit('Un inventaire est déjà en cours dans ce laboratoire.');
            }
            $inventaire = Inventaire::create(['laboratoire_id' => $laboratoireId, 'responsable_id' => $responsable->id, 'statut' => StatutInventaire::EnCours]);
            $emplacements = Emplacement::where('laboratoire_id', $laboratoireId)->pluck('id');
            $composants = Composant::whereIn('emplacement_id', $emplacements)
                ->whereIn('etat', [EtatComposant::Disponible, EtatComposant::Reserve, EtatComposant::HorsService])->pluck('id');
            foreach ($composants as $id) {
                LigneInventaire::create(['inventaire_id' => $inventaire->id, 'composant_id' => $id, 'quantite_theorique' => 1]);
            }
            foreach (Lot::whereIn('emplacement_id', $emplacements)->get() as $lot) {
                LigneInventaire::create(['inventaire_id' => $inventaire->id, 'lot_id' => $lot->id, 'quantite_theorique' => $lot->quantite_totale]);
            }
            if (! $inventaire->lignes()->exists()) {
                throw $this->conflit('Le laboratoire ne contient aucun élément à inventorier.');
            }
            $this->journal->enregistrer(ActionAudit::DebutInventaire, $responsable, $inventaire->load('laboratoire'));

            return $inventaire;
        });
    }

    public function compter(LigneInventaire $ligne, ?int $quantite): LigneInventaire
    {
        return DB::transaction(function () use ($ligne, $quantite): LigneInventaire {
            $inventaire = Inventaire::query()->lockForUpdate()->findOrFail($ligne->inventaire_id);
            if ($inventaire->statut !== StatutInventaire::EnCours) {
                throw $this->conflit('Cet inventaire est terminé.');
            }
            if ($ligne->composant_id !== null && $quantite !== null && $quantite > 1) {
                throw $this->invalide('Un composant suivi à l\'unité est présent (1) ou absent (0).');
            }
            $ligne->forceFill(['quantite_reelle' => $quantite])->save();

            return $ligne;
        });
    }

    /** Clôture : toutes les lignes comptées, puis régularisation des écarts (composants absents sortis, lots recalés). */
    public function terminerInventaire(Inventaire $inventaire, Utilisateur $responsable): Inventaire
    {
        return DB::transaction(function () use ($inventaire, $responsable): Inventaire {
            $inventaire = Inventaire::query()->lockForUpdate()->findOrFail($inventaire->id);
            if ($inventaire->statut !== StatutInventaire::EnCours) {
                throw $this->conflit('Cet inventaire est déjà terminé.');
            }
            $lignes = LigneInventaire::where('inventaire_id', $inventaire->id)->lockForUpdate()->get();
            $nonComptees = $lignes->whereNull('quantite_reelle')->count();
            if ($nonComptees > 0) {
                throw $this->conflit($nonComptees.' ligne(s) restent à compter : saisissez 0 pour un élément absent.');
            }
            foreach ($lignes as $ligne) {
                $reel = (int) $ligne->quantite_reelle;
                if ($reel === $ligne->quantite_theorique) {
                    continue;
                }
                if ($ligne->composant_id !== null) {
                    $composant = Composant::query()->lockForUpdate()->findOrFail($ligne->composant_id);
                    Reservation::where('composant_id', $composant->id)->where('statut', StatutReservation::Active)
                        ->update(['statut' => StatutReservation::Annulee, 'motif_annulation' => 'Composant introuvable lors de l\'inventaire.', 'annulee_par_id' => $responsable->id]);
                    $composant->forceFill(['etat' => EtatComposant::Sorti, 'motif_hors_service' => 'Absent lors de l\'inventaire physique.'])->save();
                } elseif ($ligne->lot_id !== null) {
                    $lot = Lot::query()->lockForUpdate()->findOrFail($ligne->lot_id);
                    if ($reel < $lot->quantite_reservee) {
                        throw $this->conflit('Le décompte d\'un lot est inférieur à sa quantité déjà réservée ('.$lot->quantite_reservee.').');
                    }
                    $this->mouvement($lot, TypeMouvement::Inventaire, $reel - $lot->quantite_totale, 'Régularisation d\'inventaire.', $responsable);
                    $lot->forceFill(['quantite_totale' => $reel])->save();
                }
                $ligne->forceFill(['regularise' => true])->save();
            }
            $inventaire->forceFill(['statut' => StatutInventaire::Termine, 'termine_le' => now()])->save();
            $this->journal->enregistrer(ActionAudit::FinInventaire, $responsable, $inventaire->load('laboratoire'),
                apres: ['ecarts' => $lignes->filter(fn (LigneInventaire $l): bool => (int) $l->quantite_reelle !== $l->quantite_theorique)->count()]);

            return $inventaire;
        });
    }
}
