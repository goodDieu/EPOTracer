<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $sujet_id
 * @property int $numero
 * @property array<string, mixed> $contenu
 * @property string|null $auteur_id
 * @property Carbon $created_at
 * @property-read Utilisateur|null $auteur
 */
class VersionSujet extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'versions_sujet';

    /** @var list<string> */
    protected $fillable = ['sujet_id', 'numero', 'contenu', 'auteur_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['contenu' => 'array', 'numero' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'auteur_id')->withTrashed();
    }
}
