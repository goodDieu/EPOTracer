<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutInventaire;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $laboratoire_id
 * @property string|null $responsable_id
 * @property StatutInventaire $statut
 * @property Carbon|null $termine_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Laboratoire $laboratoire
 * @property-read Utilisateur|null $responsable
 * @property-read Collection<int, LigneInventaire> $lignes
 */
class Inventaire extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'inventaires';

    /** @var list<string> */
    protected $fillable = ['laboratoire_id', 'responsable_id', 'statut', 'termine_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutInventaire::class, 'termine_le' => 'datetime'];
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

    /** @return HasMany<LigneInventaire, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneInventaire::class, 'inventaire_id');
    }

    public function libelleAudit(): string
    {
        return 'Inventaire · '.$this->laboratoire->nom;
    }
}
