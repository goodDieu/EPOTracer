<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $budget_id
 * @property string|null $agent_id
 * @property int|null $ancien_montant
 * @property int $nouveau_montant
 * @property string $motif
 * @property Carbon $created_at
 * @property-read BudgetEquipe $budget
 * @property-read Utilisateur|null $agent
 */
class ModificationBudget extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'modifications_budget';

    /** @var list<string> */
    protected $fillable = ['budget_id', 'agent_id', 'ancien_montant', 'nouveau_montant', 'motif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ancien_montant' => 'integer', 'nouveau_montant' => 'integer'];
    }

    /** @return BelongsTo<BudgetEquipe, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(BudgetEquipe::class, 'budget_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed();
    }
}
