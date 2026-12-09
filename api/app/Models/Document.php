<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\TypeDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property string|null $depose_par_id
 * @property TypeDocument $type
 * @property string $nom
 * @property string $chemin
 * @property string $format_mime
 * @property int $taille_octets
 * @property Carbon $created_at
 * @property-read Projet $projet
 * @property-read Utilisateur|null $deposePar
 * @property-read Collection<int, AvisDocument> $avis
 */
class Document extends Model implements Libellable
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['projet_id', 'depose_par_id', 'type', 'nom', 'chemin', 'format_mime', 'taille_octets'];

    /** @var list<string> */
    protected $hidden = ['chemin'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => TypeDocument::class, 'taille_octets' => 'integer'];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function deposePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'depose_par_id')->withTrashed();
    }

    /** @return HasMany<AvisDocument, $this> */
    public function avis(): HasMany
    {
        return $this->hasMany(AvisDocument::class);
    }

    /** @return HasMany<AccesDocument, $this> */
    public function acces(): HasMany
    {
        return $this->hasMany(AccesDocument::class);
    }

    public function libelleAudit(): string
    {
        return $this->type->libelle().' · '.$this->nom;
    }
}
