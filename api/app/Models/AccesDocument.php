<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $document_id
 * @property string $entreprise_id
 * @property string|null $accorde_par_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Document $document
 * @property-read Entreprise $entreprise
 * @property-read Utilisateur|null $accordePar
 */
class AccesDocument extends Model
{
    use HasUuids;

    protected $table = 'acces_documents';

    /** @var list<string> */
    protected $fillable = ['document_id', 'entreprise_id', 'accorde_par_id'];

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function accordePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'accorde_par_id')->withTrashed();
    }
}
