<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutListe;
use App\Enums\TypeListe;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property string|null $redacteur_id
 * @property string|null $agent_id
 * @property string|null $liste_principale_id
 * @property int $version
 * @property TypeListe $type
 * @property StatutListe $statut
 * @property Carbon|null $soumise_le
 * @property Carbon|null $decidee_le
 * @property string|null $motif_rejet
 * @property string|null $commentaire_csaf
 * @property int $total_estime
 * @property int|null $total_valide
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Projet $projet
 * @property-read Utilisateur|null $redacteur
 * @property-read Utilisateur|null $agent
 * @property-read ListeAchat|null $principale
 * @property-read Collection<int, LigneAchat> $lignes
 * @property-read Transmission|null $transmission
 * @property-read Collection<int, AmendementListe> $amendements
 */
class ListeAchat extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'listes_achat';

    /** @var list<string> */
    protected $fillable = ['projet_id', 'redacteur_id', 'agent_id', 'liste_principale_id', 'version', 'type', 'statut', 'soumise_le', 'decidee_le', 'motif_rejet', 'commentaire_csaf', 'total_estime', 'total_valide'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'type' => TypeListe::class, 'statut' => StatutListe::class, 'soumise_le' => 'datetime', 'decidee_le' => 'datetime', 'total_estime' => 'integer', 'total_valide' => 'integer'];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class, 'projet_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function redacteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'redacteur_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed();
    }

    /** @return BelongsTo<ListeAchat, $this> */
    public function principale(): BelongsTo
    {
        return $this->belongsTo(ListeAchat::class, 'liste_principale_id');
    }

    /** @return HasMany<LigneAchat, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneAchat::class, 'liste_id');
    }

    /** @return HasMany<AmendementListe, $this> */
    public function amendements(): HasMany
    {
        return $this->hasMany(AmendementListe::class, 'liste_id');
    }

    /** @return HasOne<Transmission, $this> */
    public function transmission(): HasOne
    {
        return $this->hasOne(Transmission::class, 'liste_id');
    }

    public function libelleAudit(): string
    {
        return 'Liste d\'achat v'.$this->version.' · '.$this->projet->titre;
    }
}
