<?php

namespace App\Models;

use App\Enums\RoleJury;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $soutenance_id
 * @property string $enseignant_id
 * @property RoleJury $role
 * @property-read Utilisateur $enseignant
 */
class MembreJury extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'membres_jury';

    /** @var list<string> */
    protected $fillable = ['soutenance_id', 'enseignant_id', 'role'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => RoleJury::class];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enseignant_id')->withTrashed();
    }
}
