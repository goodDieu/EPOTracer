<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Réglages de l'établissement (une seule ligne).
 *
 * @property int $id
 * @property string $nom
 * @property string|null $sigle
 * @property string|null $ministere
 * @property string|null $secretariat
 * @property string|null $direction
 * @property string|null $direction_adjointe
 * @property string $pays
 * @property string|null $devise
 * @property string|null $ville
 * @property string|null $email_expediteur
 * @property string|null $nom_expediteur
 * @property string|null $logo_chemin
 * @property Carbon|null $updated_at
 */
class Etablissement extends Model implements Libellable
{
    protected $table = 'etablissement';

    /** @var list<string> */
    protected $fillable = ['nom', 'sigle', 'ministere', 'secretariat', 'direction', 'direction_adjointe', 'pays', 'devise', 'ville', 'email_expediteur', 'nom_expediteur'];

    /** Réglages courants (créés avec des valeurs par défaut au premier accès). */
    public static function courant(): self
    {
        $etablissement = self::query()->first() ?? self::create([
            'nom' => (string) config('app.name'),
            'pays' => 'Burkina Faso',
        ])->refresh();
        // Lecture de réglages : jamais présentée comme une création (pas de 201).
        $etablissement->wasRecentlyCreated = false;

        return $etablissement;
    }

    public function libelleAudit(): string
    {
        return 'Établissement · '.$this->nom;
    }
}
