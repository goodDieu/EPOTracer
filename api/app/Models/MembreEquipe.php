<?php

namespace App\Models;

use App\Enums\RoleEquipe;
use App\Enums\StatutMembre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Appartenance (ou invitation) d'un étudiant à une équipe.
 *
 * @property string $id
 * @property string $equipe_id
 * @property string $etudiant_id
 * @property string $annee_id
 * @property StatutMembre $statut
 * @property RoleEquipe|null $role
 * @property string|null $invite_par_id
 * @property Carbon|null $repondu_le
 * @property Carbon $created_at
 * @property-read Equipe $equipe
 * @property-read Utilisateur $etudiant
 * @property-read Utilisateur|null $invitePar
 */
class MembreEquipe extends Model
{
    use HasUuids;

    protected $table = 'membres_equipe';

    /** @var list<string> */
    protected $fillable = ['equipe_id', 'etudiant_id', 'annee_id', 'statut', 'role', 'invite_par_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutMembre::class, 'role' => RoleEquipe::class, 'repondu_le' => 'datetime'];
    }

    /** @return BelongsTo<Equipe, $this> */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'etudiant_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function invitePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'invite_par_id')->withTrashed();
    }
}
