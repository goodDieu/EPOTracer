<?php

namespace App\Models;

use App\Enums\StatutAffectation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $composant_id
 * @property string $projet_id
 * @property Carbon $remis_le
 * @property Carbon|null $restitue_le
 * @property StatutAffectation $statut
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Composant $composant
 * @property-read Projet $projet
 */
class Affectation extends Model
{
    use HasUuids;

    protected $table = 'affectations';

    /** @var list<string> */
    protected $fillable = ['composant_id', 'projet_id', 'remis_le', 'restitue_le', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['remis_le' => 'datetime', 'restitue_le' => 'datetime', 'statut' => StatutAffectation::class];
    }

    /** @return BelongsTo<Composant, $this> */
    public function composant(): BelongsTo
    {
        return $this->belongsTo(Composant::class, 'composant_id');
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }
}
