<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $raison_sociale
 * @property string|null $secteur_activite
 * @property string|null $adresse
 * @property string|null $ville
 * @property string|null $pays
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $site_web
 */
class Entreprise extends Model implements Libellable
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['raison_sociale', 'secteur_activite', 'adresse', 'ville', 'pays', 'telephone', 'email', 'site_web'];

    public function libelleAudit(): string
    {
        return 'Entreprise · '.$this->raison_sociale;
    }
}
