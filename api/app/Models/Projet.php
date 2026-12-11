<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\ModeAffectation;
use App\Enums\StatutProjet;
use App\Enums\TypeProjet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Projet : un sujet attribué à une équipe pour une année.
 *
 * @property string $id
 * @property string $equipe_id
 * @property string $sujet_id
 * @property string $annee_id
 * @property string $departement_id
 * @property string|null $projet_source_id
 * @property string|null $laboratoire_id
 * @property string|null $entreprise_parrain_id
 * @property string $titre
 * @property TypeProjet $type_projet
 * @property StatutProjet $statut
 * @property ModeAffectation $mode_affectation
 * @property string|null $motif_exception
 * @property bool $aucun_achat_necessaire
 * @property Carbon $date_affectation
 * @property bool $publie_base_connaissances
 * @property Carbon|null $publie_le
 * @property string|null $difficultes_complement
 * @property string|null $pistes_complement
 * @property-read Collection<int, RessourceProjet> $ressources
 * @property Carbon $created_at
 * @property-read Collection<int, ListeAchat> $listesAchat
 * @property-read Collection<int, Reservation> $reservations
 * @property-read Collection<int, Affectation> $affectations
 * @property-read Restitution|null $restitution
 * @property-read Equipe $equipe
 * @property-read Sujet $sujet
 * @property-read AnneeAcademique $annee
 * @property-read Departement $departement
 * @property-read Laboratoire|null $laboratoire
 * @property-read Entreprise|null $entrepriseParrain
 * @property-read Projet|null $projetSource
 * @property-read FichePassation|null $passation
 */
class Projet extends Model implements Libellable
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'equipe_id', 'sujet_id', 'annee_id', 'departement_id', 'projet_source_id', 'laboratoire_id', 'entreprise_parrain_id',
        'titre', 'type_projet', 'statut', 'mode_affectation', 'motif_exception', 'aucun_achat_necessaire', 'date_affectation',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type_projet' => TypeProjet::class,
            'statut' => StatutProjet::class,
            'mode_affectation' => ModeAffectation::class,
            'aucun_achat_necessaire' => 'boolean',
            'publie_base_connaissances' => 'boolean',
            'date_affectation' => 'date',
            'publie_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<Equipe, $this> */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    /** @return BelongsTo<Sujet, $this> */
    public function sujet(): BelongsTo
    {
        return $this->belongsTo(Sujet::class);
    }

    /** @return BelongsTo<AnneeAcademique, $this> */
    public function annee(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Laboratoire, $this> */
    public function laboratoire(): BelongsTo
    {
        return $this->belongsTo(Laboratoire::class);
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entrepriseParrain(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_parrain_id');
    }

    /** @return BelongsTo<Projet, $this> */
    public function projetSource(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_source_id');
    }

    /** @return HasMany<HistoriqueEtat, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueEtat::class)->orderBy('id');
    }

    /** @return HasMany<Rencontre, $this> */
    public function rencontres(): HasMany
    {
        return $this->hasMany(Rencontre::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasMany<Soutenance, $this> */
    public function soutenances(): HasMany
    {
        return $this->hasMany(Soutenance::class);
    }

    /** @return HasOne<FichePassation, $this> */
    public function passation(): HasOne
    {
        return $this->hasOne(FichePassation::class);
    }

    /** Les encadrants du projet sont ceux de son sujet. */
    /** @return HasMany<ListeAchat, $this> */
    public function listesAchat(): HasMany
    {
        return $this->hasMany(ListeAchat::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<Affectation, $this> */
    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }

    /** @return HasMany<BonRemise, $this> */
    public function bonsRemise(): HasMany
    {
        return $this->hasMany(BonRemise::class);
    }

    /** @return HasOne<Restitution, $this> */
    public function restitution(): HasOne
    {
        return $this->hasOne(Restitution::class);
    }

    /** @return HasMany<DemandeParrainage, $this> */
    public function demandesParrainage(): HasMany
    {
        return $this->hasMany(DemandeParrainage::class);
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function estEncadrePar(Utilisateur $utilisateur): bool
    {
        return Encadrement::where('sujet_id', $this->sujet_id)->where('enseignant_id', $utilisateur->id)->exists();
    }

    public function libelleAudit(): string
    {
        return 'Projet · '.$this->titre;
    }

    /** @return HasMany<RessourceProjet, $this> */
    public function ressources(): HasMany
    {
        return $this->hasMany(RessourceProjet::class);
    }

    /** Projet visible dans la base de connaissances (clôturé et publié). */
    public function estPublie(): bool
    {
        return $this->statut === StatutProjet::Cloture && $this->publie_base_connaissances;
    }
}
