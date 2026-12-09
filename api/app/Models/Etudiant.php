<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $utilisateur_id
 * @property string $ine
 * @property string|null $departement_id
 * @property string|null $filiere_id
 * @property string|null $classe_id
 * @property-read Departement|null $departement
 * @property-read Classe|null $classe
 * @property-read Filiere|null $filiere
 */
class Etudiant extends Model
{
    protected $primaryKey = 'utilisateur_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['utilisateur_id', 'ine', 'departement_id', 'filiere_id', 'classe_id'];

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

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }
}
