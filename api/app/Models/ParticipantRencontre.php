<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $rencontre_id
 * @property string $etudiant_id
 * @property bool|null $present
 * @property-read Utilisateur $etudiant
 */
class ParticipantRencontre extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'participants_rencontre';

    /** @var list<string> */
    protected $fillable = ['rencontre_id', 'etudiant_id', 'present'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['present' => 'boolean'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'etudiant_id')->withTrashed();
    }
}
