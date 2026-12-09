<?php

namespace App\Models;

use App\Enums\TypeProjet;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $departement_id
 * @property TypeProjet $type_projet
 * @property int $taille_equipe_max
 */
class RegleDepartement extends Model
{
    use HasUuids;

    /** Taille maximale appliquée quand le département n'a pas défini de règle. */
    public const TAILLE_PAR_DEFAUT = 4;

    protected $table = 'regles_departement';

    /** @var list<string> */
    protected $fillable = ['departement_id', 'type_projet', 'taille_equipe_max'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type_projet' => TypeProjet::class, 'taille_equipe_max' => 'integer'];
    }

    public static function tailleMax(string $departementId, TypeProjet $type): int
    {
        return (int) (self::where('departement_id', $departementId)->where('type_projet', $type)->value('taille_equipe_max') ?? self::TAILLE_PAR_DEFAUT);
    }
}
