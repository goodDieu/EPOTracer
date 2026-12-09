<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Models\Concerns\LibelleAudit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $nom
 * @property string $code
 * @property string|null $description
 * @property-read Collection<int, Utilisateur> $responsables
 * @property-read Collection<int, Emplacement> $emplacements
 */
class Laboratoire extends Model implements Libellable
{
    use HasUuids, LibelleAudit;

    /** @var list<string> */
    protected $fillable = ['nom', 'code', 'description'];

    /** @return BelongsToMany<Utilisateur, $this> */
    public function responsables(): BelongsToMany
    {
        return $this->belongsToMany(Utilisateur::class, 'laboratoire_responsable');
    }

    /** @return HasMany<Emplacement, $this> */
    public function emplacements(): HasMany
    {
        return $this->hasMany(Emplacement::class);
    }

    protected function typeAudit(): string
    {
        return 'Laboratoire';
    }
}
