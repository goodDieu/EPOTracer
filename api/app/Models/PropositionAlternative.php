<?php

namespace App\Models;

use App\Enums\StatutAlternative;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ligne_remise_id
 * @property string|null $modele_id
 * @property string|null $responsable_id
 * @property string|null $repondant_id
 * @property string $description
 * @property int|null $prix_estime
 * @property StatutAlternative $statut
 * @property Carbon|null $repondue_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LigneRemise $ligneRemise
 * @property-read ModeleComposant|null $modele
 * @property-read Utilisateur|null $responsable
 * @property-read Utilisateur|null $repondant
 */
class PropositionAlternative extends Model
{
    use HasUuids;

    protected $table = 'propositions_alternative';

    /** @var list<string> */
    protected $fillable = ['ligne_remise_id', 'modele_id', 'responsable_id', 'repondant_id', 'description', 'prix_estime', 'statut', 'repondue_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['prix_estime' => 'integer', 'statut' => StatutAlternative::class, 'repondue_le' => 'datetime'];
    }

    /** @return BelongsTo<LigneRemise, $this> */
    public function ligneRemise(): BelongsTo
    {
        return $this->belongsTo(LigneRemise::class, 'ligne_remise_id');
    }

    /** @return BelongsTo<ModeleComposant, $this> */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleComposant::class, 'modele_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'responsable_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function repondant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'repondant_id')->withTrashed();
    }
}
