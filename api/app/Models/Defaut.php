<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\DecisionDefaut;
use App\Enums\StatutDefaut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $composant_id
 * @property string $etudiant_id
 * @property string|null $affectation_id
 * @property string|null $responsable_id
 * @property string $description
 * @property StatutDefaut $statut
 * @property DecisionDefaut|null $decision
 * @property string|null $commentaire
 * @property Carbon|null $traite_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Composant $composant
 * @property-read Utilisateur $etudiant
 * @property-read Affectation|null $affectation
 * @property-read Utilisateur|null $responsable
 */
class Defaut extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'defauts';

    /** @var list<string> */
    protected $fillable = ['composant_id', 'etudiant_id', 'affectation_id', 'responsable_id', 'description', 'statut', 'decision', 'commentaire', 'traite_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutDefaut::class, 'decision' => DecisionDefaut::class, 'traite_le' => 'datetime'];
    }

    /** @return BelongsTo<Composant, $this> */
    public function composant(): BelongsTo
    {
        return $this->belongsTo(Composant::class, 'composant_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'etudiant_id')->withTrashed();
    }

    /** @return BelongsTo<Affectation, $this> */
    public function affectation(): BelongsTo
    {
        return $this->belongsTo(Affectation::class, 'affectation_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'responsable_id')->withTrashed();
    }

    public function libelleAudit(): string
    {
        return 'Défaut · '.$this->composant->identifiant;
    }
}
