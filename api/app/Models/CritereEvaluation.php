<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $grille_id
 * @property string $intitule
 * @property string|null $description
 * @property int $bareme
 * @property string $poids
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read GrilleEvaluation $grille
 */
class CritereEvaluation extends Model
{
    use HasUuids;

    protected $table = 'criteres_evaluation';

    /** @var list<string> */
    protected $fillable = ['grille_id', 'intitule', 'description', 'bareme', 'poids', 'position'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['poids' => 'decimal:2', 'bareme' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<GrilleEvaluation, $this> */
    public function grille(): BelongsTo
    {
        return $this->belongsTo(GrilleEvaluation::class, 'grille_id');
    }
}
