<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $parent_id
 * @property string $libelle
 * @property string|null $description
 * @property bool $actif
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read CategorieComposant|null $parent
 * @property-read Collection<int, CategorieComposant> $enfants
 * @property-read Collection<int, ModeleComposant> $modeles
 */
class CategorieComposant extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'categories_composant';

    /** @var list<string> */
    protected $fillable = ['parent_id', 'libelle', 'description', 'actif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return BelongsTo<CategorieComposant, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(CategorieComposant::class, 'parent_id');
    }

    /** @return HasMany<CategorieComposant, $this> */
    public function enfants(): HasMany
    {
        return $this->hasMany(CategorieComposant::class, 'parent_id');
    }

    /** @return HasMany<ModeleComposant, $this> */
    public function modeles(): HasMany
    {
        return $this->hasMany(ModeleComposant::class, 'categorie_id');
    }

    public function libelleAudit(): string
    {
        return 'Catégorie · '.$this->libelle;
    }
}
