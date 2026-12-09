<?php

namespace App\Models;

use App\Enums\StatutLigneAchat;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $liste_id
 * @property string|null $modele_id
 * @property string $designation
 * @property int $quantite_demandee
 * @property int|null $quantite_accordee
 * @property int $prix_unitaire
 * @property string|null $justification
 * @property StatutLigneAchat $statut
 * @property string|null $motif_refus
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ListeAchat $liste
 * @property-read ModeleComposant|null $modele
 */
class LigneAchat extends Model
{
    use HasUuids;

    protected $table = 'lignes_achat';

    /** @var list<string> */
    protected $fillable = ['liste_id', 'modele_id', 'designation', 'quantite_demandee', 'quantite_accordee', 'prix_unitaire', 'justification', 'statut', 'motif_refus', 'position'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantite_demandee' => 'integer', 'quantite_accordee' => 'integer', 'prix_unitaire' => 'integer', 'statut' => StatutLigneAchat::class, 'position' => 'integer'];
    }

    /** @return BelongsTo<ListeAchat, $this> */
    public function liste(): BelongsTo
    {
        return $this->belongsTo(ListeAchat::class, 'liste_id');
    }

    /** @return BelongsTo<ModeleComposant, $this> */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleComposant::class, 'modele_id');
    }
}
