<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $equipe_id
 * @property string|null $agent_id
 * @property int $montant
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Equipe $equipe
 * @property-read Utilisateur|null $agent
 * @property-read Collection<int, ModificationBudget> $modifications
 */
class BudgetEquipe extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'budgets_equipe';

    /** @var list<string> */
    protected $fillable = ['equipe_id', 'agent_id', 'montant'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }

    /** @return BelongsTo<Equipe, $this> */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class, 'equipe_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed();
    }

    /** @return HasMany<ModificationBudget, $this> */
    public function modifications(): HasMany
    {
        return $this->hasMany(ModificationBudget::class, 'budget_id');
    }

    public function libelleAudit(): string
    {
        return 'Budget · équipe '.$this->equipe->nom;
    }
}
