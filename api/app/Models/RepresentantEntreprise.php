<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $utilisateur_id
 * @property string $entreprise_id
 * @property string|null $poste
 * @property-read Entreprise $entreprise
 */
class RepresentantEntreprise extends Model
{
    protected $table = 'representants_entreprise';

    protected $primaryKey = 'utilisateur_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['utilisateur_id', 'entreprise_id', 'poste'];

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }
}
