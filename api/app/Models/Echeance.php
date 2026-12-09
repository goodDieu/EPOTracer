<?php

namespace App\Models;

use App\Enums\NatureEcheance;
use App\Enums\TypeProjet;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $annee_id
 * @property string $departement_id
 * @property NatureEcheance $nature
 * @property TypeProjet $type_projet
 * @property Carbon $date_limite
 * @property-read Departement $departement
 */
class Echeance extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['annee_id', 'departement_id', 'nature', 'type_projet', 'date_limite'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nature' => NatureEcheance::class, 'type_projet' => TypeProjet::class, 'date_limite' => 'date'];
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }
}
