<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\NatureProjet;
use App\Enums\NiveauEtude;
use App\Enums\OrigineSujet;
use App\Enums\RoleEncadrement;
use App\Enums\StatutSujet;
use App\Enums\TypeProjet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sujet de projet (proposé par un enseignant, une entreprise ou une équipe d'étudiants),
 * décrit selon les rubriques de la fiche de projet officielle.
 *
 * @property string $id
 * @property string|null $specification_chemin
 * @property string|null $specification_nom
 * @property string $departement_id
 * @property OrigineSujet $origine
 * @property string $proposant_id
 * @property string|null $equipe_id
 * @property string|null $entreprise_id
 * @property string|null $projet_source_id
 * @property TypeProjet $type_projet
 * @property StatutSujet $statut
 * @property int $version
 * @property string|null $motif_refus
 * @property string $titre
 * @property NatureProjet $nature
 * @property string|null $description
 * @property string|null $objectif_general
 * @property list<string> $objectifs_specifiques
 * @property list<string> $taches
 * @property list<string> $mots_cles
 * @property NiveauEtude|null $niveau_etude
 * @property string|null $filiere_id
 * @property string|null $competences
 * @property list<string> $bibliographies
 * @property Carbon|null $soumis_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Departement $departement
 * @property-read Utilisateur $proposant
 * @property-read Equipe|null $equipe
 * @property-read Entreprise|null $entreprise
 * @property-read Filiere|null $filiere
 * @property-read Projet|null $projetSource
 * @property-read Collection<int, Encadrement> $encadrements
 * @property-read Collection<int, Projet> $projets
 */
class Sujet extends Model implements Libellable
{
    use HasUuids;

    /** Rubriques de la fiche, dans l'ordre du modèle. */
    public const RUBRIQUES = [
        'titre', 'nature', 'description', 'objectif_general', 'objectifs_specifiques', 'taches',
        'mots_cles', 'niveau_etude', 'filiere_id', 'competences', 'bibliographies',
    ];

    /** Rubriques à éléments multiples : au moins deux éléments chacune. */
    public const LISTES = ['objectifs_specifiques', 'taches', 'mots_cles', 'bibliographies'];

    /** @var list<string> */
    protected $fillable = [
        'departement_id', 'origine', 'proposant_id', 'equipe_id', 'entreprise_id', 'projet_source_id', 'type_projet', 'statut',
        'titre', 'nature', 'description', 'objectif_general', 'objectifs_specifiques', 'taches', 'mots_cles',
        'niveau_etude', 'filiere_id', 'competences', 'bibliographies',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'objectifs_specifiques' => '[]',
        'taches' => '[]',
        'mots_cles' => '[]',
        'bibliographies' => '[]',
        'nature' => 'ACADEMIQUE',
        'version' => 0,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'origine' => OrigineSujet::class,
            'type_projet' => TypeProjet::class,
            'statut' => StatutSujet::class,
            'nature' => NatureProjet::class,
            'niveau_etude' => NiveauEtude::class,
            'objectifs_specifiques' => 'array',
            'taches' => 'array',
            'mots_cles' => 'array',
            'bibliographies' => 'array',
            'soumis_le' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function proposant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'proposant_id')->withTrashed();
    }

    /** @return BelongsTo<Equipe, $this> */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }

    /** @return BelongsTo<Filiere, $this> */
    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    /** @return BelongsTo<Projet, $this> */
    public function projetSource(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_source_id');
    }

    /** @return HasMany<Encadrement, $this> */
    public function encadrements(): HasMany
    {
        return $this->hasMany(Encadrement::class);
    }

    /** @return HasMany<Projet, $this> */
    public function projets(): HasMany
    {
        return $this->hasMany(Projet::class);
    }

    /** @return HasMany<VersionSujet, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(VersionSujet::class)->orderBy('numero');
    }

    /** @return HasMany<HistoriqueEtat, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueEtat::class)->orderBy('id');
    }

    /** @return HasMany<AvisPertinence, $this> */
    public function avis(): HasMany
    {
        return $this->hasMany(AvisPertinence::class);
    }

    /** Origine affichée : « Enseignant · nom complet », « Équipe · nom », « Entreprise · raison sociale ». */
    public function libelleOrigine(): string
    {
        return match ($this->origine) {
            OrigineSujet::Enseignant => 'Enseignant · '.$this->proposant->nom_complet,
            OrigineSujet::Etudiants => 'Équipe · '.($this->equipe->nom ?? $this->proposant->nom_complet),
            OrigineSujet::Entreprise => 'Entreprise · '.($this->entreprise->raison_sociale ?? $this->proposant->nom_complet),
        };
    }

    /**
     * Auteur(s) de la fiche : l'enseignant, les membres de l'équipe, ou le représentant de l'entreprise.
     *
     * @return list<string>
     */
    public function auteurs(): array
    {
        if ($this->origine === OrigineSujet::Etudiants && $this->equipe !== null) {
            return array_values($this->equipe->membres()->with('etudiant')->get()
                ->map(fn (MembreEquipe $m): string => $m->etudiant->nom_complet)->all());

        }
        if ($this->origine === OrigineSujet::Entreprise && $this->entreprise !== null) {
            return [$this->proposant->nom_complet.' ('.$this->entreprise->raison_sociale.')'];
        }

        return [$this->proposant->nom_complet];
    }

    public function encadrant(RoleEncadrement $role): ?Encadrement
    {
        return $this->encadrements->firstWhere('role', $role);
    }

    /**
     * Contenu figé de la fiche (pour les versions et les exports).
     *
     * @return array<string, mixed>
     */
    public function contenuFiche(): array
    {
        return [
            'titre' => $this->titre,
            'auteurs' => $this->auteurs(),
            'type_projet' => $this->type_projet->value,
            'nature' => $this->nature->value,
            'description' => $this->description,
            'objectif_general' => $this->objectif_general,
            'objectifs_specifiques' => $this->objectifs_specifiques,
            'taches' => $this->taches,
            'mots_cles' => $this->mots_cles,
            'niveau_etude' => $this->niveau_etude?->value,
            'filiere' => $this->filiere->nom ?? $this->departement->nom,
            'competences' => $this->competences,
            'bibliographies' => $this->bibliographies,
        ];
    }

    public function libelleAudit(): string
    {
        return 'Sujet · '.$this->titre;
    }
}
