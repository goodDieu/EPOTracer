<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $utilisateur_id
 * @property string|null $fonction
 * @property string|null $mot_de_passe_par_defaut
 * @property Carbon|null $mot_de_passe_par_defaut_defini_le
 */
class Administrateur extends Model
{
    protected $primaryKey = 'utilisateur_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['utilisateur_id', 'fonction'];

    /** @var list<string> */
    protected $hidden = ['mot_de_passe_par_defaut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mot_de_passe_par_defaut_defini_le' => 'datetime'];
    }
}
