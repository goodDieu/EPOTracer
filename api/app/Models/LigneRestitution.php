<?php

namespace App\Models;

use App\Enums\DecisionRestitution;
use App\Enums\EtatRestitution;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $restitution_id
 * @property string|null $affectation_id
 * @property EtatRestitution $etat
 * @property DecisionRestitution $decision
 * @property string|null $commentaire
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Restitution $restitution
 * @property-read Affectation|null $affectation
 */
class LigneRestitution extends Model
{
    use HasUuids;

    protected $table = 'lignes_restitution';

    /** @var list<string> */
    protected $fillable = ['restitution_id', 'affectation_id', 'etat', 'decision', 'commentaire'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['etat' => EtatRestitution::class, 'decision' => DecisionRestitution::class];
    }

    /** @return BelongsTo<Restitution, $this> */
    public function restitution(): BelongsTo
    {
        return $this->belongsTo(Restitution::class, 'restitution_id');
    }

    /** @return BelongsTo<Affectation, $this> */
    public function affectation(): BelongsTo
    {
        return $this->belongsTo(Affectation::class, 'affectation_id');
    }
}
