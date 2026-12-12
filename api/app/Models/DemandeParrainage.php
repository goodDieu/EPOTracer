<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutParrainage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property string $entreprise_id
 * @property string|null $representant_id
 * @property string|null $message
 * @property StatutParrainage $statut
 * @property string|null $motif_refus
 * @property string|null $decide_par_id
 * @property Carbon|null $decidee_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Projet $projet
 * @property-read Entreprise $entreprise
 * @property-read Utilisateur|null $representant
 * @property-read Utilisateur|null $decidePar
 */
class DemandeParrainage extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'demandes_parrainage';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'entreprise_id', 'representant_id', 'message', 'statut', 'motif_refus', 'decide_par_id', 'decidee_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutParrainage::class, 'decidee_le' => 'datetime'];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function representant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'representant_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function decidePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'decide_par_id')->withTrashed();
    }

    public function libelleAudit(): string
    {
        return 'Parrainage · '.$this->projet->titre;
    }
}
