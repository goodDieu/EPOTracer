<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Models\Concerns\LibelleAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $id
 * @property string|null $institut_id
 * @property string $nom
 * @property string $code
 * @property int $duree_reservation_jours
 * @property-read Institut|null $institut
 * @property-read ChefDepartement|null $chefActuel
 */
class Departement extends Model implements Libellable
{
    use HasUuids, LibelleAudit;

    /** @var list<string> */
    protected $fillable = ['institut_id', 'nom', 'code', 'duree_reservation_jours'];

    /** @return BelongsTo<Institut, $this> */
    public function institut(): BelongsTo
    {
        return $this->belongsTo(Institut::class);
    }

    /** @return HasMany<Filiere, $this> */
    public function filieres(): HasMany
    {
        return $this->hasMany(Filiere::class);
    }

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    /** @return HasMany<RegleDepartement, $this> */
    public function regles(): HasMany
    {
        return $this->hasMany(RegleDepartement::class);
    }

    /** @return HasOne<ChefDepartement, $this> */
    public function chefActuel(): HasOne
    {
        return $this->hasOne(ChefDepartement::class)->whereNull('date_fin');
    }

    /** @return HasMany<ChefDepartement, $this> */
    public function historiqueChefs(): HasMany
    {
        return $this->hasMany(ChefDepartement::class)->latest('date_debut');
    }

    protected function typeAudit(): string
    {
        return 'Département';
    }
}
