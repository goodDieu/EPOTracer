<?php

namespace App\Models;

use App\Enums\EtatPrototype;
use App\Enums\StatutPassation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fiche de passation : état du prototype, difficultés et pistes pour l'équipe suivante.
 *
 * @property string $id
 * @property string $projet_id
 * @property string|null $redacteur_id
 * @property EtatPrototype $etat_prototype
 * @property string|null $difficultes
 * @property string|null $pistes_amelioration
 * @property StatutPassation $statut
 * @property EtatPrototype|null $etat_confirme
 * @property string|null $commentaire_enseignant
 * @property string|null $confirmeur_id
 * @property Carbon|null $confirme_le
 * @property Carbon $updated_at
 * @property-read Utilisateur|null $redacteur
 * @property-read Utilisateur|null $confirmeur
 */
class FichePassation extends Model
{
    use HasUuids;

    protected $table = 'fiches_passation';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'redacteur_id', 'etat_prototype', 'difficultes', 'pistes_amelioration', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['etat_prototype' => EtatPrototype::class, 'etat_confirme' => EtatPrototype::class, 'statut' => StatutPassation::class, 'confirme_le' => 'datetime'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function redacteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'redacteur_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function confirmeur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'confirmeur_id')->withTrashed();
    }
}
