<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Transition d'état d'un sujet ou d'un projet (ajout seul).
 *
 * @property int $id
 * @property string|null $sujet_id
 * @property string|null $projet_id
 * @property string|null $auteur_id
 * @property string|null $etat_avant
 * @property string $etat_apres
 * @property string|null $commentaire
 * @property Carbon $created_at
 * @property-read Utilisateur|null $auteur
 */
class HistoriqueEtat extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'historique_etats';

    /** @var list<string> */
    protected $fillable = ['sujet_id', 'projet_id', 'auteur_id', 'etat_avant', 'etat_apres', 'commentaire'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('L\'historique est en ajout seul.'));
        static::deleting(fn () => throw new LogicException('L\'historique est en ajout seul.'));
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'auteur_id')->withTrashed();
    }
}
