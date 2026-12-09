<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Models\Concerns\LibelleAudit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $departement_id
 * @property string|null $filiere_id
 * @property string $nom
 * @property-read Departement $departement
 * @property-read Filiere|null $filiere
 */
class Classe extends Model implements Libellable
{
    use HasUuids, LibelleAudit;

    protected $table = 'classes';

    /** @var list<string> */
    protected $fillable = ['departement_id', 'filiere_id', 'nom'];

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Filiere, $this> */
    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    protected function typeAudit(): string
    {
        return 'Classe';
    }
}
