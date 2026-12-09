<?php

namespace App\Models;

use App\Enums\StatutSignalement;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Signalement d'un souci sur une fiche de la base de connaissances.
 *
 * @property string $id
 * @property string $projet_id
 * @property string|null $utilisateur_id
 * @property string $description
 * @property StatutSignalement $statut
 * @property string|null $reponse
 * @property Carbon $created_at
 * @property-read Projet $projet
 * @property-read Utilisateur|null $utilisateur
 */
class Signalement extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['projet_id', 'utilisateur_id', 'description', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutSignalement::class];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id')->withTrashed();
    }
}
