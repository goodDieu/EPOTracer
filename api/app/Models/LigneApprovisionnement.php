<?php

namespace App\Models;

use App\Enums\StatutApprovisionnement;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $transmission_id
 * @property string $ligne_achat_id
 * @property StatutApprovisionnement $statut
 * @property int|null $quantite_recue
 * @property int|null $prix_reel_unitaire
 * @property string|null $fournisseur
 * @property Carbon|null $commandee_le
 * @property Carbon|null $recue_le
 * @property string|null $motif_indisponibilite
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Transmission $transmission
 * @property-read LigneAchat $ligneAchat
 */
class LigneApprovisionnement extends Model
{
    use HasUuids;

    protected $table = 'lignes_approvisionnement';

    /** @var list<string> */
    protected $fillable = ['transmission_id', 'ligne_achat_id', 'statut', 'quantite_recue', 'prix_reel_unitaire', 'fournisseur', 'commandee_le', 'recue_le', 'motif_indisponibilite'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutApprovisionnement::class, 'quantite_recue' => 'integer', 'prix_reel_unitaire' => 'integer', 'commandee_le' => 'date', 'recue_le' => 'date'];
    }

    /** @return BelongsTo<Transmission, $this> */
    public function transmission(): BelongsTo
    {
        return $this->belongsTo(Transmission::class, 'transmission_id');
    }

    /** @return BelongsTo<LigneAchat, $this> */
    public function ligneAchat(): BelongsTo
    {
        return $this->belongsTo(LigneAchat::class, 'ligne_achat_id');
    }
}
