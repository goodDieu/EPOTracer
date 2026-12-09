<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\RoleEquipe;
use App\Enums\StatutEquipe;
use App\Enums\StatutMembre;
use App\Enums\TypeProjet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Équipe d'étudiants pour une année universitaire.
 *
 * @property string $id
 * @property string $annee_id
 * @property string $departement_id
 * @property string|null $classe_id
 * @property string $nom
 * @property TypeProjet $type_projet
 * @property StatutEquipe $statut
 * @property Carbon|null $dissoute_le
 * @property Carbon $created_at
 * @property-read BudgetEquipe|null $budget
 * @property-read AnneeAcademique $annee
 * @property-read Departement $departement
 * @property-read Classe|null $classe
 * @property-read Collection<int, MembreEquipe> $membres
 * @property-read Collection<int, MembreEquipe> $invitations
 * @property-read MembreEquipe|null $chef
 * @property-read Projet|null $projet
 */
class Equipe extends Model implements Libellable
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['annee_id', 'departement_id', 'classe_id', 'nom', 'type_projet', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type_projet' => TypeProjet::class, 'statut' => StatutEquipe::class, 'dissoute_le' => 'datetime'];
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

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * Membres actuels (invitation acceptée).
     *
     * @return HasMany<MembreEquipe, $this>
     */
    public function membres(): HasMany
    {
        return $this->hasMany(MembreEquipe::class)->where('statut', StatutMembre::Acceptee);
    }

    /**
     * Invitations en attente.
     *
     * @return HasMany<MembreEquipe, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(MembreEquipe::class)->where('statut', StatutMembre::EnAttente);
    }

    /** @return HasOne<MembreEquipe, $this> */
    public function chef(): HasOne
    {
        return $this->hasOne(MembreEquipe::class)->where('statut', StatutMembre::Acceptee)->where('role', RoleEquipe::Chef);
    }

    /** @return HasOne<Projet, $this> */
    public function projet(): HasOne
    {
        return $this->hasOne(Projet::class);
    }

    /** @return HasOne<BudgetEquipe, $this> */
    public function budget(): HasOne
    {
        return $this->hasOne(BudgetEquipe::class);
    }

    public function estActive(): bool
    {
        return $this->statut === StatutEquipe::Active;
    }

    public function aPourChef(Utilisateur $utilisateur): bool
    {
        return $this->chef()->where('etudiant_id', $utilisateur->id)->exists();
    }

    public function aPourMembre(Utilisateur $utilisateur): bool
    {
        return $this->membres()->where('etudiant_id', $utilisateur->id)->exists();
    }

    /**
     * @param  Builder<Equipe>  $requete
     */
    public function scopeActives(Builder $requete): void
    {
        $requete->where('statut', StatutEquipe::Active);
    }

    public function libelleAudit(): string
    {
        return 'Équipe · '.$this->nom;
    }
}
