<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutBon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property string $laboratoire_id
 * @property string|null $responsable_id
 * @property StatutBon $statut
 * @property Carbon|null $confirme_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Projet $projet
 * @property-read Laboratoire $laboratoire
 * @property-read Utilisateur|null $responsable
 * @property-read Collection<int, LigneRemise> $lignes
 * @property-read Collection<int, AccuseReception> $accuses
 */
class BonRemise extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'bons_remise';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'laboratoire_id', 'responsable_id', 'statut', 'confirme_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutBon::class, 'confirme_le' => 'datetime'];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<Laboratoire, $this> */
    public function laboratoire(): BelongsTo
    {
        return $this->belongsTo(Laboratoire::class, 'laboratoire_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'responsable_id')->withTrashed();
    }

    /** @return HasMany<LigneRemise, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneRemise::class, 'bon_id');
    }

    /** @return HasMany<AccuseReception, $this> */
    public function accuses(): HasMany
    {
        return $this->hasMany(AccuseReception::class, 'bon_id');
    }

    public function libelleAudit(): string
    {
        return 'Bon de remise · '.$this->projet->titre;
    }
}
