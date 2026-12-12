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
 * @property string $projet_id
 * @property string|null $responsable_id
 * @property string|null $commentaire
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Projet $projet
 * @property-read Utilisateur|null $responsable
 * @property-read Collection<int, LigneRestitution> $lignes
 */
class Restitution extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'restitutions';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'responsable_id', 'commentaire'];

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'responsable_id')->withTrashed();
    }

    /** @return HasMany<LigneRestitution, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneRestitution::class, 'restitution_id');
    }

    public function libelleAudit(): string
    {
        return 'Restitution · '.$this->projet->titre;
    }
}
