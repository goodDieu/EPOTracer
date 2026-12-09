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
 * @property string $modele_id
 * @property string $emplacement_id
 * @property int $quantite_totale
 * @property int $quantite_reservee
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ModeleComposant $modele
 * @property-read Emplacement $emplacement
 * @property-read Collection<int, MouvementStock> $mouvements
 */
class Lot extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'lots';

    /** @var list<string> */
    protected $fillable = ['modele_id', 'emplacement_id', 'quantite_totale', 'quantite_reservee'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantite_totale' => 'integer', 'quantite_reservee' => 'integer'];
    }

    /** @return BelongsTo<ModeleComposant, $this> */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleComposant::class, 'modele_id');
    }

    /** @return BelongsTo<Emplacement, $this> */
    public function emplacement(): BelongsTo
    {
        return $this->belongsTo(Emplacement::class, 'emplacement_id');
    }

    /** @return HasMany<MouvementStock, $this> */
    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class, 'lot_id');
    }

    public function libelleAudit(): string
    {
        return 'Lot · '.$this->modele->designation;
    }
}
