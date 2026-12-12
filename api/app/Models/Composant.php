<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\EtatComposant;
use App\Enums\OrigineComposant;
use App\Enums\ProprieteComposant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $modele_id
 * @property string|null $emplacement_id
 * @property string|null $proprietaire_id
 * @property string $identifiant
 * @property EtatComposant $etat
 * @property ProprieteComposant $propriete
 * @property OrigineComposant $origine
 * @property Carbon|null $date_acquisition
 * @property string|null $motif_hors_service
 * @property int $impressions_etiquette
 * @property Carbon|null $etiquette_imprimee_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ModeleComposant $modele
 * @property-read Emplacement|null $emplacement
 * @property-read Utilisateur|null $proprietaire
 * @property-read Collection<int, Affectation> $affectations
 * @property-read Collection<int, Defaut> $defauts
 */
class Composant extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'composants';

    /** @var list<string> */
    protected $fillable = ['modele_id', 'emplacement_id', 'proprietaire_id', 'identifiant', 'etat', 'propriete', 'origine', 'date_acquisition', 'motif_hors_service', 'impressions_etiquette', 'etiquette_imprimee_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['etat' => EtatComposant::class, 'propriete' => ProprieteComposant::class, 'origine' => OrigineComposant::class, 'date_acquisition' => 'date', 'impressions_etiquette' => 'integer', 'etiquette_imprimee_le' => 'datetime'];
    }

    /** @return BelongsTo<ModeleComposant, $this> */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleComposant::class, 'modele_id');
    }

    /** @return BelongsTo<Emplacement, $this> */
    public function emplacement(): BelongsTo
    {
        return $this->belongsTo(Emplacement::class, 'emplacement_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function proprietaire(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'proprietaire_id')->withTrashed();
    }

    /** @return HasMany<Affectation, $this> */
    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class, 'composant_id');
    }

    /** @return HasMany<Defaut, $this> */
    public function defauts(): HasMany
    {
        return $this->hasMany(Defaut::class, 'composant_id');
    }

    public function libelleAudit(): string
    {
        return 'Composant '.$this->identifiant.' · '.$this->modele->designation;
    }
}
