<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $utilisateur_id
 * @property string|null $departement_id
 * @property string|null $grade
 * @property string|null $specialite
 * @property-read Departement|null $departement
 */
class Enseignant extends Model
{
    protected $primaryKey = 'utilisateur_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['utilisateur_id', 'departement_id', 'grade', 'specialite'];

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }
}
