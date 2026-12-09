<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lecture critique d'un rapport par un enseignant.
 *
 * @property string $id
 * @property string $document_id
 * @property string $enseignant_id
 * @property string $critique
 * @property string|null $remarques
 * @property string|null $suggestions
 * @property Carbon $updated_at
 * @property-read Utilisateur $enseignant
 */
class AvisDocument extends Model
{
    use HasUuids;

    protected $table = 'avis_documents';

    /** @var list<string> */
    protected $fillable = ['document_id', 'enseignant_id', 'critique', 'remarques', 'suggestions'];

    /** @return BelongsTo<Utilisateur, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enseignant_id')->withTrashed();
    }
}
