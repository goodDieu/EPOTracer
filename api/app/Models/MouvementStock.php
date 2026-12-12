<?php

namespace App\Models;

use App\Enums\TypeMouvement;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $lot_id
 * @property string|null $projet_id
 * @property string|null $utilisateur_id
 * @property TypeMouvement $type
 * @property int $quantite
 * @property string|null $motif
 * @property Carbon $created_at
 * @property-read Lot $lot
 * @property-read Projet|null $projet
 * @property-read Utilisateur|null $utilisateur
 */
class MouvementStock extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'mouvements_stock';

    /** @var list<string> */
    protected $fillable = ['lot_id', 'projet_id', 'utilisateur_id', 'type', 'quantite', 'motif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => TypeMouvement::class, 'quantite' => 'integer'];
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id')->withTrashed();
    }
}
