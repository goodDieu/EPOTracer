<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutDemandeEntreprise;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $entreprise_id
 * @property string $representant_id
 * @property string|null $departement_id
 * @property StatutDemandeEntreprise $statut
 * @property string|null $motif_refus
 * @property string|null $decide_par_id
 * @property Carbon|null $decide_le
 * @property Carbon $created_at
 * @property-read Entreprise $entreprise
 * @property-read Utilisateur $representant
 * @property-read Departement|null $departement
 * @property-read Utilisateur|null $decidePar
 */
class DemandeCompteEntreprise extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'demandes_compte_entreprise';

    /** @var list<string> */
    protected $fillable = ['entreprise_id', 'representant_id', 'departement_id', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutDemandeEntreprise::class, 'decide_le' => 'datetime'];
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function representant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'representant_id')->withTrashed();
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function decidePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'decide_par_id')->withTrashed();
    }

    public function libelleAudit(): string
    {
        return 'Demande de compte entreprise · '.$this->entreprise->raison_sociale;
    }
}
