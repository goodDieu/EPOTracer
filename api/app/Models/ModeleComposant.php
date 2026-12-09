<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\ModeSuivi;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $categorie_id
 * @property string $designation
 * @property string|null $reference
 * @property string|null $fabricant
 * @property string|null $caracteristiques
 * @property int|null $prix_indicatif
 * @property ModeSuivi $mode_suivi
 * @property bool $actif
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read CategorieComposant $categorie
 * @property-read Collection<int, Composant> $composants
 * @property-read Collection<int, Lot> $lots
 */
class ModeleComposant extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'modeles_composant';

    /** @var list<string> */
    protected $fillable = ['categorie_id', 'designation', 'reference', 'fabricant', 'caracteristiques', 'prix_indicatif', 'mode_suivi', 'actif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['prix_indicatif' => 'integer', 'mode_suivi' => ModeSuivi::class, 'actif' => 'boolean'];
    }

    /** @return BelongsTo<CategorieComposant, $this> */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieComposant::class, 'categorie_id');
    }

    /** @return HasMany<Composant, $this> */
    public function composants(): HasMany
    {
        return $this->hasMany(Composant::class, 'modele_id');
    }

    /** @return HasMany<Lot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class, 'modele_id');
    }

    public function libelleAudit(): string
    {
        return 'Modèle · '.$this->designation;
    }
}
