<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $intitule
 * @property string $version
 * @property bool $actif
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, CritereEvaluation> $criteres
 */
class GrilleEvaluation extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'grilles_evaluation';

    /** @var list<string> */
    protected $fillable = ['intitule', 'version', 'actif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return HasMany<CritereEvaluation, $this> */
    public function criteres(): HasMany
    {
        return $this->hasMany(CritereEvaluation::class, 'grille_id');
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'grille_id');
    }

    public function libelleAudit(): string
    {
        return 'Grille · '.$this->intitule;
    }
}
