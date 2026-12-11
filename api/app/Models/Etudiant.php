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

    /** Département → Filière → Classe : la classe fixe la filière, la filière fixe le département. */
    protected static function booted(): void
    {
        static::saving(function (self $ligne): void {
            if ($ligne->classe_id !== null && $ligne->isDirty('classe_id')) {
                $classe = Classe::query()->find($ligne->classe_id, ['filiere_id', 'departement_id']);
                if ($classe instanceof Classe) {
                    $ligne->filiere_id = $classe->filiere_id;
                    $ligne->departement_id = $classe->departement_id;
                }
            } elseif ($ligne->filiere_id !== null && $ligne->isDirty('filiere_id')) {
                $departement = Filiere::query()->whereKey($ligne->filiere_id)->value('departement_id');
                if (is_string($departement)) {
                    $ligne->departement_id = $departement;
                }
            }
        });
    }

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
