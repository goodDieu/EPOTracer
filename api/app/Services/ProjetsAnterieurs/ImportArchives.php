<?php

namespace App\Services\ProjetsAnterieurs;

use App\Enums\CodeErreur;
use App\Enums\EtatPrototype;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use App\Models\Departement;
use App\Models\Filiere;
use App\Models\ProjetArchive;
use App\Models\Utilisateur;
use App\Services\LecteurTableur;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Import en masse de projets antérieurs (Excel, CSV ou JSON) : lecture, contrôle ligne par ligne,
 * détection des doublons (même titre, même année, même département), puis création en brouillon.
 */
final class ImportArchives
{
    public const LIGNES_MAX = 2000;

    /** Colonnes du modèle, dans l'ordre. */
    public const COLONNES = [
        'reference', 'annee', 'departement', 'filiere', 'classe', 'type', 'titre', 'resume', 'mots_cles', 'objectifs', 'resultats',
        'etat_prototype', 'difficultes', 'pistes_amelioration', 'etudiants', 'encadrants', 'entreprise', 'materiel', 'liens',
    ];

    public function __construct(private readonly LecteurTableur $tableur) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function lire(UploadedFile $fichier): array
    {
        $extension = Str::lower($fichier->getClientOriginalExtension());
        if ($extension === 'json') {
            try {
                $contenu = json_decode((string) file_get_contents((string) $fichier->getRealPath()), true, 32, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                throw $this->erreur('Le fichier JSON est illisible. Partez du modèle téléchargeable.');
            }
            $liste = is_array($contenu) && array_is_list($contenu) ? $contenu : (is_array($contenu) ? ($contenu['projets'] ?? []) : []);
            $lignes = [];
            foreach ((array) $liste as $i => $projet) {
                $lignes[] = ['_ligne' => (string) ($i + 1), ...array_map(fn (mixed $v): mixed => is_array($v) ? $v : (is_scalar($v) ? trim((string) $v) : ''), (array) $projet)];
            }
        } else {
            $lignes = $this->tableur->lire($fichier, self::LIGNES_MAX);
        }
        if ($lignes === []) {
            throw $this->erreur('Le fichier ne contient aucun projet.');
        }
        if (count($lignes) > self::LIGNES_MAX) {
            throw $this->erreur('Le fichier contient plus de '.self::LIGNES_MAX.' projets : découpez-le.');
        }

        return $lignes;
    }

    /**
     * Contrôle chaque ligne. Statut : VALIDE, ERREUR ou DOUBLON (déjà présent, ou répété dans le fichier).
     *
     * @param  list<array<string, mixed>>  $lignes
     * @return array{lignes: list<array<string, mixed>>, resume: array{total: int, valides: int, erreurs: int, doublons: int}}
     */
    public function analyser(array $lignes, Utilisateur $auteur): array
    {
        $departements = Departement::all();
        $filieres = Filiere::all();
        $vus = [];
        $resultat = [];
        foreach ($lignes as $ligne) {
            $erreurs = [];
            $titre = $this->texte($ligne['titre'] ?? '');
            $annee = $this->annee($this->texte($ligne['annee'] ?? ''));
            $resume = $this->texte($ligne['resume'] ?? '');
            $departement = $this->departement($departements, $this->texte($ligne['departement'] ?? ''), $auteur);

            if ($titre === '') {
                $erreurs[] = 'titre manquant';
            }
            if ($annee === null) {
                $erreurs[] = 'année manquante ou invalide (format attendu : 2022-2023)';
            }
            if ($resume === '') {
                $erreurs[] = 'résumé manquant';
            }
            if ($departement === null) {
                $erreurs[] = $this->texte($ligne['departement'] ?? '') === '' ? 'département manquant' : 'département « '.$this->texte($ligne['departement'] ?? '').' » inconnu';
            } elseif (! ($auteur->estAdministrateur() || $auteur->departementDirigeId() === $departement->id)) {
                $erreurs[] = 'vous ne gérez pas le département « '.$departement->nom.' »';
            }
            // Département → Filière : la filière est obligatoire et doit exister dans le département.
            $nomFiliere = $this->texte($ligne['filiere'] ?? '');
            $filiere = null;
            if ($nomFiliere === '') {
                $erreurs[] = 'filière manquante';
            } elseif ($departement !== null) {
                $filiere = $filieres->first(fn (Filiere $f): bool => $f->departement_id === $departement->id && $this->normaliser($f->nom) === $this->normaliser($nomFiliere));
                if ($filiere === null) {
                    $erreurs[] = 'filière « '.$nomFiliere.' » inconnue dans le département « '.$departement->nom.' »';
                }
            }
            $type = $this->type($this->texte($ligne['type'] ?? ''));
            if ($type === false) {
                $erreurs[] = 'type inconnu (PFA ou PFE)';
            }
            $etat = $this->etat($this->texte($ligne['etat_prototype'] ?? ''));
            if ($etat === false) {
                $erreurs[] = 'état du prototype inconnu (fonctionnel, partiel ou non fonctionnel)';
            }
            $liens = $this->liens($ligne['liens'] ?? '');
            if ($liens === false) {
                $erreurs[] = 'lien invalide (une adresse commençant par http:// ou https://)';
            }

            $donnees = null;
            $statut = $erreurs === [] ? 'VALIDE' : 'ERREUR';
            if ($erreurs === [] && $annee !== null) {
                $cle = $departement->id.'|'.$annee.'|'.$this->normaliser($titre);
                $existe = ProjetArchive::where('departement_id', $departement->id)->where('annee', $annee)
                    ->whereRaw('public.epo_normaliser(titre) = public.epo_normaliser(?)', [$titre])->exists();
                if ($existe || isset($vus[$cle])) {
                    $statut = 'DOUBLON';
                    $erreurs[] = $existe ? 'déjà présent (même titre, même année, même département)' : 'répété dans le fichier';
                }
                $vus[$cle] = true;
                $donnees = [
                    'departement_id' => $departement->id,
                    'filiere_id' => $filiere->id,
                    'classe' => $this->texte($ligne['classe'] ?? '') ?: null,
                    'annee' => $annee,
                    'type_projet' => $type ?: null,
                    'reference' => mb_substr($this->texte($ligne['reference'] ?? ''), 0, 50) ?: null,
                    'titre' => mb_substr($titre, 0, 255),
                    'resume' => $resume,
                    'objectifs' => $this->texte($ligne['objectifs'] ?? '') ?: null,
                    'resultats' => $this->texte($ligne['resultats'] ?? '') ?: null,
                    'etat_prototype' => $etat ?: null,
                    'difficultes' => $this->texte($ligne['difficultes'] ?? '') ?: null,
                    'pistes_amelioration' => $this->texte($ligne['pistes_amelioration'] ?? '') ?: null,
                    'mots_cles' => $this->liste($ligne['mots_cles'] ?? ''),
                    'etudiants' => $this->liste($ligne['etudiants'] ?? ''),
                    'encadrants' => $this->liste($ligne['encadrants'] ?? ''),
                    'entreprise' => $this->texte($ligne['entreprise'] ?? '') ?: null,
                    'materiel' => array_map(fn (string $d): array => ['designation' => $d], $this->liste($ligne['materiel'] ?? '')),
                    'liens' => $liens ?: [],
                ];
            }

            $resultat[] = [
                'ligne' => (int) ($ligne['_ligne'] ?? 0),
                'titre' => $titre,
                'annee' => $annee ?? $this->texte($ligne['annee'] ?? ''),
                'departement' => $departement->nom ?? $this->texte($ligne['departement'] ?? ''),
                'filiere' => $filiere->nom ?? $nomFiliere,
                'statut' => $statut,
                'erreurs' => $erreurs,
                'donnees' => $donnees,
            ];
        }

        $compte = fn (string $s): int => count(array_filter($resultat, fn (array $l): bool => $l['statut'] === $s));

        return ['lignes' => $resultat, 'resume' => ['total' => count($resultat), 'valides' => $compte('VALIDE'), 'erreurs' => $compte('ERREUR'), 'doublons' => $compte('DOUBLON')]];
    }

    /**
     * Encadrants nommés dans l'archive qui correspondent sans ambiguïté à un compte enseignant du département.
     *
     * @param  list<string>  $noms
     * @return list<string> identifiants des comptes
     */
    public function comptesEncadrants(array $noms, string $departementId): array
    {
        if ($noms === []) {
            return [];
        }
        $enseignants = Utilisateur::query()->where('type_profil', TypeProfil::Enseignant)
            ->whereHas('enseignant', fn ($q) => $q->where('departement_id', $departementId))->get(['id', 'nom', 'prenom']);
        $ids = [];
        foreach ($noms as $nom) {
            $cle = $this->normaliser($nom);
            $correspondants = $enseignants->filter(fn (Utilisateur $u): bool => in_array($cle, [$this->normaliser($u->prenom.' '.$u->nom), $this->normaliser($u->nom.' '.$u->prenom)], true));
            if ($correspondants->count() === 1) {
                $ids[] = (string) $correspondants->first()?->id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function texte(mixed $valeur): string
    {
        return is_scalar($valeur) ? trim((string) $valeur) : '';
    }

    private function normaliser(string $texte): string
    {
        return Str::lower(trim((string) preg_replace('/\s+/', ' ', Str::ascii($texte))));
    }

    /** « 2022-2023 », « 2022/2023 » ou « 2022 - 2023 » ; années consécutives. */
    private function annee(string $valeur): ?string
    {
        if (! preg_match('/^(\d{4})\s*[-\/]\s*(\d{4})$/', $valeur, $m) || (int) $m[2] !== (int) $m[1] + 1) {
            return null;
        }

        return $m[1].'-'.$m[2];
    }

    /** @param  Collection<int, Departement>  $departements */
    private function departement(Collection $departements, string $valeur, Utilisateur $auteur): ?Departement
    {
        if ($valeur === '') {
            $dirige = $auteur->departementDirigeId();

            return $dirige !== null ? $departements->firstWhere('id', $dirige) : null;
        }
        $cle = $this->normaliser($valeur);

        return $departements->first(fn (Departement $d): bool => $this->normaliser($d->nom) === $cle || $this->normaliser((string) $d->code) === $cle);
    }

    private function type(string $valeur): string|false
    {
        if ($valeur === '') {
            return '';
        }

        return TypeProjet::tryFrom(Str::upper($valeur))->value ?? false;
    }

    private function etat(string $valeur): string|false
    {
        if ($valeur === '') {
            return '';
        }

        return match (str_replace([' ', '-'], '_', $this->normaliser($valeur))) {
            'fonctionnel' => EtatPrototype::Fonctionnel->value,
            'partiel', 'partiellement_fonctionnel' => EtatPrototype::Partiel->value,
            'non_fonctionnel' => EtatPrototype::NonFonctionnel->value,
            default => false,
        };
    }

    /**
     * Valeurs séparées par « ; » (ou déjà en tableau dans le JSON).
     *
     * @return list<string>
     */
    private function liste(mixed $valeur): array
    {
        $elements = is_array($valeur) ? $valeur : explode(';', $this->texte($valeur));

        return array_values(array_unique(array_filter(array_map(fn (mixed $e): string => mb_substr($this->texte($e), 0, 150), $elements), fn (string $e): bool => $e !== '')));
    }

    /**
     * « Libellé | https://… ; https://… » : liste de liens.
     *
     * @return list<array{libelle: string, url: string}>|false
     */
    private function liens(mixed $valeur): array|false
    {
        $liens = [];
        foreach ($this->liste($valeur) as $element) {
            [$libelle, $url] = str_contains($element, '|') ? array_map('trim', explode('|', $element, 2)) : ['', trim($element)];
            if (! preg_match('#^https?://\S+$#i', $url)) {
                return false;
            }
            $liens[] = ['libelle' => $libelle !== '' ? $libelle : (string) parse_url($url, PHP_URL_HOST), 'url' => $url];
        }

        return $liens;
    }

    private function erreur(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::Validation, 422);
    }
}
