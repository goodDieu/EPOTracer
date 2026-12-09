<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\TypeEmplacement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $laboratoire_id
 * @property string $nom
 * @property TypeEmplacement $type
 * @property string|null $description
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Laboratoire $laboratoire
 * @property-read Collection<int, Composant> $composants
 * @property-read Collection<int, Lot> $lots
 */
class Emplacement extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'emplacements';

    /** @var list<string> */
    protected $fillable = ['laboratoire_id', 'nom', 'type', 'description'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => TypeEmplacement::class];
    }

    /** @return BelongsTo<Laboratoire, $this> */
    public function laboratoire(): BelongsTo
    {
        return $this->belongsTo(Laboratoire::class);
    }

    /** @return HasMany<Composant, $this> */
    public function composants(): HasMany
    {
        return $this->hasMany(Composant::class, 'emplacement_id');
    }

    /** @return HasMany<Lot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class, 'emplacement_id');
    }

    public function libelleAudit(): string
    {
        return 'Emplacement · '.$this->nom;
    }
}
