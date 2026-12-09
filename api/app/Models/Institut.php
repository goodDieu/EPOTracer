<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Models\Concerns\LibelleAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $nom
 * @property string $code
 * @property string|null $description
 */
class Institut extends Model implements Libellable
{
    use HasUuids, LibelleAudit;

    /** @var list<string> */
    protected $fillable = ['nom', 'code', 'description'];

    /** @return HasMany<Departement, $this> */
    public function departements(): HasMany
    {
        return $this->hasMany(Departement::class);
    }

    protected function typeAudit(): string
    {
        return 'Institut';
    }
}
