<?php

namespace App\Models;

use App\Enums\SensAvis;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $sujet_id
 * @property string $enseignant_id
 * @property SensAvis $sens
 * @property string|null $commentaire
 * @property Carbon $updated_at
 * @property-read Utilisateur $enseignant
 */
class AvisPertinence extends Model
{
    use HasUuids;

    protected $table = 'avis_pertinence';

    /** @var list<string> */
    protected $fillable = ['sujet_id', 'enseignant_id', 'sens', 'commentaire'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sens' => SensAvis::class];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enseignant_id')->withTrashed();
    }
}
