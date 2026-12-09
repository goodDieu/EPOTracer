<?php

namespace App\Models;

use App\Enums\StatutLigneRemise;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $bon_id
 * @property string|null $ligne_achat_id
 * @property string|null $reservation_id
 * @property string|null $composant_id
 * @property string|null $lot_id
 * @property string|null $affectation_id
 * @property string $designation
 * @property int $quantite_attendue
 * @property int $quantite_remise
 * @property StatutLigneRemise $statut
 * @property string|null $commentaire
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read BonRemise $bon
 * @property-read LigneAchat|null $ligneAchat
 * @property-read Reservation|null $reservation
 * @property-read Composant|null $composant
 * @property-read Lot|null $lot
 * @property-read Affectation|null $affectation
 * @property-read Collection<int, PropositionAlternative> $alternatives
 */
class LigneRemise extends Model
{
    use HasUuids;

    protected $table = 'lignes_remise';

    /** @var list<string> */
    protected $fillable = ['bon_id', 'ligne_achat_id', 'reservation_id', 'composant_id', 'lot_id', 'affectation_id', 'designation', 'quantite_attendue', 'quantite_remise', 'statut', 'commentaire'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantite_attendue' => 'integer', 'quantite_remise' => 'integer', 'statut' => StatutLigneRemise::class];
    }

    /** @return BelongsTo<BonRemise, $this> */
    public function bon(): BelongsTo
    {
        return $this->belongsTo(BonRemise::class, 'bon_id');
    }

    /** @return BelongsTo<LigneAchat, $this> */
    public function ligneAchat(): BelongsTo
    {
        return $this->belongsTo(LigneAchat::class, 'ligne_achat_id');
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservation_id');
    }

    /** @return BelongsTo<Composant, $this> */
    public function composant(): BelongsTo
    {
        return $this->belongsTo(Composant::class, 'composant_id');
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    /** @return BelongsTo<Affectation, $this> */
    public function affectation(): BelongsTo
    {
        return $this->belongsTo(Affectation::class, 'affectation_id');
    }

    /** @return HasMany<PropositionAlternative, $this> */
    public function alternatives(): HasMany
    {
        return $this->hasMany(PropositionAlternative::class, 'ligne_remise_id');
    }
}
