<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Models\Concerns\LibelleAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $departement_id
 * @property string $nom
 * @property string|null $description
 * @property-read Departement $departement
 */
class Filiere extends Model implements Libellable
{
    use HasUuids, LibelleAudit;

    /** @var list<string> */
    protected $fillable = ['departement_id', 'nom', 'description'];

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return HasMany<Classe, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class);
    }

    protected function typeAudit(): string
    {
        return 'Filière';
    }
}
