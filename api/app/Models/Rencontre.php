<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\FormeRencontre;
use App\Enums\StatutRencontre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Rencontre entre une équipe et son encadrant.
 *
 * @property string $id
 * @property string $projet_id
 * @property string $enseignant_id
 * @property string|null $demandee_par_id
 * @property string $objet
 * @property FormeRencontre $forme
 * @property string|null $lieu
 * @property Carbon $date_initiale
 * @property Carbon $date_prevue
 * @property Carbon|null $date_effective
 * @property StatutRencontre $statut
 * @property string|null $motif_report
 * @property string|null $motif_annulation
 * @property-read Projet $projet
 * @property-read Utilisateur $enseignant
 * @property-read Utilisateur|null $demandeePar
 * @property-read Collection<int, ParticipantRencontre> $participants
 * @property-read CompteRendu|null $compteRendu
 */
class Rencontre extends Model implements Libellable
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['projet_id', 'enseignant_id', 'demandee_par_id', 'objet', 'forme', 'lieu', 'date_initiale', 'date_prevue', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'forme' => FormeRencontre::class, 'statut' => StatutRencontre::class,
            'date_initiale' => 'datetime', 'date_prevue' => 'datetime', 'date_effective' => 'datetime',
        ];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enseignant_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function demandeePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'demandee_par_id')->withTrashed();
    }

    /** @return HasMany<ParticipantRencontre, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ParticipantRencontre::class);
    }

    /** @return HasOne<CompteRendu, $this> */
    public function compteRendu(): HasOne
    {
        return $this->hasOne(CompteRendu::class);
    }

    public function libelleAudit(): string
    {
        return 'Rencontre · '.$this->objet;
    }
}
