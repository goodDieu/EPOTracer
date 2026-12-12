<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $transmission_id
 * @property string|null $responsable_id
 * @property string|null $commentaire
 * @property int $total_reel
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Transmission $transmission
 * @property-read Utilisateur|null $responsable
 */
class RapportApprovisionnement extends Model
{
    use HasUuids;

    protected $table = 'rapports_approvisionnement';

    /** @var list<string> */
    protected $fillable = ['transmission_id', 'responsable_id', 'commentaire', 'total_reel'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['total_reel' => 'integer'];
    }

    /** @return BelongsTo<Transmission, $this> */
    public function transmission(): BelongsTo
    {
        return $this->belongsTo(Transmission::class, 'transmission_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'responsable_id')->withTrashed();
    }
}
