<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $inventaire_id
 * @property string|null $composant_id
 * @property string|null $lot_id
 * @property int $quantite_theorique
 * @property int|null $quantite_reelle
 * @property bool $regularise
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Inventaire $inventaire
 * @property-read Composant|null $composant
 * @property-read Lot|null $lot
 */
class LigneInventaire extends Model
{
    use HasUuids;

    protected $table = 'lignes_inventaire';

    /** @var list<string> */
    protected $fillable = ['inventaire_id', 'composant_id', 'lot_id', 'quantite_theorique', 'quantite_reelle', 'regularise'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantite_theorique' => 'integer', 'quantite_reelle' => 'integer', 'regularise' => 'boolean'];
    }

    /** @return BelongsTo<Inventaire, $this> */
    public function inventaire(): BelongsTo
    {
        return $this->belongsTo(Inventaire::class, 'inventaire_id');
    }

    /** @return BelongsTo<Composant, $this> */
    public function composant(): BelongsTo
    {
        return $this->belongsTo(Composant::class, 'composant_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }
}
