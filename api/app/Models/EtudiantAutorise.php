<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ligne de la liste officielle des étudiants de l'établissement.
 *
 * @property string $id
 * @property string $ine
 * @property string $email
 * @property string|null $institut_id
 * @property string $departement_id
 * @property string|null $classe_id
 * @property string|null $utilisateur_id
 * @property Carbon|null $inscrit_le
 * @property-read Institut|null $institut
 * @property-read Departement $departement
 * @property-read Classe|null $classe
 * @property-read Utilisateur|null $utilisateur
 */
class EtudiantAutorise extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'etudiants_autorises';

    /** @var list<string> */
    protected $fillable = ['ine', 'email', 'institut_id', 'departement_id', 'classe_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inscrit_le' => 'datetime'];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $v): string => mb_strtolower(trim($v)));
    }

    /** @return Attribute<string, string> */
    protected function ine(): Attribute
    {
        return Attribute::make(set: fn (string $v): string => mb_strtoupper(trim($v)));
    }

    public function estInscrit(): bool
    {
        return $this->utilisateur_id !== null;
    }

    /** @return BelongsTo<Institut, $this> */
    public function institut(): BelongsTo
    {
        return $this->belongsTo(Institut::class);
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }

    public function libelleAudit(): string
    {
        return 'Liste officielle · '.$this->ine;
    }
}
