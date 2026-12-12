<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $liste_id
 * @property string|null $agent_id
 * @property string $motif
 * @property array<string, mixed> $avant
 * @property array<string, mixed> $apres
 * @property Carbon $created_at
 * @property-read ListeAchat $liste
 * @property-read Utilisateur|null $agent
 */
class AmendementListe extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'amendements_liste';

    /** @var list<string> */
    protected $fillable = ['liste_id', 'agent_id', 'motif', 'avant', 'apres'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['avant' => 'array', 'apres' => 'array'];
    }

    /** @return BelongsTo<ListeAchat, $this> */
    public function liste(): BelongsTo
    {
        return $this->belongsTo(ListeAchat::class, 'liste_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed();
    }
}
