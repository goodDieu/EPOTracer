<?php

namespace App\Models;

use App\Enums\Satisfaction;
use App\Enums\StatutCompteRendu;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $rencontre_id
 * @property StatutCompteRendu $statut
 * @property int $revision
 * @property string $grandes_lignes
 * @property string|null $recommandations
 * @property string|null $suggestions
 * @property string|null $remarques
 * @property string|null $constat
 * @property Satisfaction|null $etat_satisfaction
 * @property string|null $commentaire_enseignant
 * @property string|null $redacteur_id
 * @property Carbon $updated_at
 * @property-read Rencontre $rencontre
 * @property-read Utilisateur|null $redacteur
 * @property-read Collection<int, VersionCompteRendu> $versions
 */
class CompteRendu extends Model
{
    use HasUuids;

    public const CHAMPS = ['grandes_lignes', 'recommandations', 'suggestions', 'remarques', 'constat', 'etat_satisfaction'];

    protected $table = 'comptes_rendus';

    /** @var list<string> */
    protected $fillable = ['rencontre_id', 'statut', 'revision', 'grandes_lignes', 'recommandations', 'suggestions', 'remarques', 'constat', 'etat_satisfaction', 'redacteur_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutCompteRendu::class, 'etat_satisfaction' => Satisfaction::class, 'revision' => 'integer'];
    }

    /** @return BelongsTo<Rencontre, $this> */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function redacteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'redacteur_id')->withTrashed();
    }

    /** @return HasMany<VersionCompteRendu, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(VersionCompteRendu::class)->orderByDesc('version');
    }
}
