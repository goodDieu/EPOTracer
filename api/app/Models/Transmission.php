<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $liste_id
 * @property string $laboratoire_id
 * @property string|null $agent_id
 * @property string|null $commentaire
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ListeAchat $liste
 * @property-read Laboratoire $laboratoire
 * @property-read Utilisateur|null $agent
 * @property-read Collection<int, LigneApprovisionnement> $lignes
 * @property-read RapportApprovisionnement|null $rapport
 */
class Transmission extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'transmissions';

    /** @var list<string> */
    protected $fillable = ['liste_id', 'laboratoire_id', 'agent_id', 'commentaire'];

    /** @return BelongsTo<ListeAchat, $this> */
    public function liste(): BelongsTo
    {
        return $this->belongsTo(ListeAchat::class, 'liste_id');
    }

    /** @return BelongsTo<Laboratoire, $this> */
    public function laboratoire(): BelongsTo
    {
        return $this->belongsTo(Laboratoire::class, 'laboratoire_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed();
    }

    /** @return HasMany<LigneApprovisionnement, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneApprovisionnement::class, 'transmission_id');
    }

    /** @return HasOne<RapportApprovisionnement, $this> */
    public function rapport(): HasOne
    {
        return $this->hasOne(RapportApprovisionnement::class, 'transmission_id');
    }

    public function libelleAudit(): string
    {
        return 'Approvisionnement · '.$this->liste->projet->titre;
    }
}
