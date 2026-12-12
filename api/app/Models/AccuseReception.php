<?php

namespace App\Models;

use App\Enums\TypePiece;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $bon_id
 * @property string $etudiant_id
 * @property TypePiece $type_piece
 * @property string|null $reference_piece
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read BonRemise $bon
 * @property-read Utilisateur $etudiant
 */
class AccuseReception extends Model
{
    use HasUuids;

    protected $table = 'accuses_reception';

    /** @var list<string> */
    protected $fillable = ['bon_id', 'etudiant_id', 'type_piece', 'reference_piece'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type_piece' => TypePiece::class];
    }

    /** @return BelongsTo<BonRemise, $this> */
    public function bon(): BelongsTo
    {
        return $this->belongsTo(BonRemise::class, 'bon_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'etudiant_id')->withTrashed();
    }
}
