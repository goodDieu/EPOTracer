<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutBon;
use App\Enums\StatutReservation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property string $etudiant_id
 * @property string|null $composant_id
 * @property string|null $lot_id
 * @property string|null $annulee_par_id
 * @property string|null $ligne_achat_id
 * @property int $quantite
 * @property Carbon $expire_le
 * @property StatutReservation $statut
 * @property string|null $motif_annulation
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Projet $projet
 * @property-read Utilisateur $etudiant
 * @property-read Composant|null $composant
 * @property-read Lot|null $lot
 * @property-read Utilisateur|null $annuleePar
 * @property-read LigneAchat|null $ligneAchat
 */
class Reservation extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'reservations';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'etudiant_id', 'composant_id', 'lot_id', 'annulee_par_id', 'ligne_achat_id', 'quantite', 'expire_le', 'statut', 'motif_annulation'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantite' => 'integer', 'expire_le' => 'datetime', 'statut' => StatutReservation::class];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'etudiant_id')->withTrashed();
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

    /**
     * Lignes d'un bon de remise encore en préparation qui reprennent cette réservation.
     *
     * @return HasMany<LigneRemise, $this>
     */
    public function lignesRemiseOuvertes(): HasMany
    {
        return $this->hasMany(LigneRemise::class, 'reservation_id')->whereHas('bon', fn ($q) => $q->where('statut', StatutBon::EnCours->value));
    }

    /** @return BelongsTo<LigneAchat, $this> */
    public function ligneAchat(): BelongsTo
    {
        return $this->belongsTo(LigneAchat::class, 'ligne_achat_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function annuleePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'annulee_par_id')->withTrashed();
    }

    public function libelleAudit(): string
    {
        return 'Réservation · '.$this->projet->titre;
    }
}
