<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $evaluation_id
 * @property string $critere_id
 * @property string $note
 * @property string|null $commentaire
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Evaluation $evaluation
 * @property-read CritereEvaluation $critere
 */
class NoteCritere extends Model
{
    use HasUuids;

    protected $table = 'notes_critere';

    /** @var list<string> */
    protected $fillable = ['evaluation_id', 'critere_id', 'note', 'commentaire'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['note' => 'decimal:2'];
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class, 'evaluation_id');
    }

    /** @return BelongsTo<CritereEvaluation, $this> */
    public function critere(): BelongsTo
    {
        return $this->belongsTo(CritereEvaluation::class, 'critere_id');
    }
}
