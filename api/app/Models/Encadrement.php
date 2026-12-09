<?php

namespace App\Models;

use App\Enums\RoleEncadrement;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $sujet_id
 * @property string $enseignant_id
 * @property RoleEncadrement $role
 * @property-read Utilisateur $enseignant
 * @property-read Sujet $sujet
 */
class Encadrement extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['sujet_id', 'enseignant_id', 'role'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => RoleEncadrement::class];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enseignant_id')->withTrashed();
    }

    /** @return BelongsTo<Sujet, $this> */
    public function sujet(): BelongsTo
    {
        return $this->belongsTo(Sujet::class);
    }
}
