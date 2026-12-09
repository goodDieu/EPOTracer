<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutSoutenance;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $projet_id
 * @property Carbon $date_soutenance
 * @property string $lieu
 * @property StatutSoutenance $statut
 * @property string|null $motif_annulation
 * @property string|null $resultat
 * @property string|null $note
 * @property-read Projet $projet
 * @property-read Collection<int, MembreJury> $jury
 */
class Soutenance extends Model implements Libellable
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['projet_id', 'date_soutenance', 'lieu', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date_soutenance' => 'datetime', 'statut' => StatutSoutenance::class, 'note' => 'decimal:2'];
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    /** @return HasMany<MembreJury, $this> */
    public function jury(): HasMany
    {
        return $this->hasMany(MembreJury::class);
    }

    public function libelleAudit(): string
    {
        return 'Soutenance · '.$this->projet->titre;
    }
}
