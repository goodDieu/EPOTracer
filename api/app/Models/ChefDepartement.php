<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Affectation datée d'un enseignant comme chef de département.
 *
 * @property string $id
 * @property string $departement_id
 * @property string $enseignant_id
 * @property Carbon $date_debut
 * @property Carbon|null $date_fin
 * @property-read Departement $departement
 * @property-read Utilisateur $enseignant
 */
class ChefDepartement extends Model
{
    use HasUuids;

    protected $table = 'chefs_departement';

    /** @var list<string> */
    protected $fillable = ['departement_id', 'enseignant_id', 'date_debut', 'date_fin'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date_debut' => 'date', 'date_fin' => 'date'];
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function enseignant(): BelongsTo
    {
        // Historique : le nom reste affiché même si le compte a été supprimé depuis.
        return $this->belongsTo(Utilisateur::class, 'enseignant_id')->withTrashed();
    }
}
