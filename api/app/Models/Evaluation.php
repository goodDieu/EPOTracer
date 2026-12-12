<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutEvaluation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property string $grille_id
 * @property string $entreprise_id
 * @property string|null $evaluateur_id
 * @property string|null $commentaire
 * @property string|null $note_globale
 * @property StatutEvaluation $statut
 * @property Carbon|null $publiee_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Projet $projet
 * @property-read GrilleEvaluation $grille
 * @property-read Entreprise $entreprise
 * @property-read Utilisateur|null $evaluateur
 * @property-read Collection<int, NoteCritere> $notes
 */
class Evaluation extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'evaluations';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'grille_id', 'entreprise_id', 'evaluateur_id', 'commentaire', 'note_globale', 'statut', 'publiee_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['note_globale' => 'decimal:2', 'statut' => StatutEvaluation::class, 'publiee_le' => 'datetime'];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<GrilleEvaluation, $this> */
    public function grille(): BelongsTo
    {
        return $this->belongsTo(GrilleEvaluation::class, 'grille_id');
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function evaluateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'evaluateur_id')->withTrashed();
    }

    /** @return HasMany<NoteCritere, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(NoteCritere::class, 'evaluation_id');
    }

    public function libelleAudit(): string
    {
        return 'Évaluation · '.$this->projet->titre;
    }
}
