<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ligne_remise_id
 * @property string $etudiant_id
 * @property string|null $composant_id
 * @property string $designation
 * @property int $quantite
 * @property int $prix_declare
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LigneRemise $ligneRemise
 * @property-read Utilisateur $etudiant
 * @property-read Composant|null $composant
 */
class AchatPersonnel extends Model
{
    use HasUuids;

    protected $table = 'achats_personnels';

    /** @var list<string> */
    protected $fillable = ['ligne_remise_id', 'etudiant_id', 'composant_id', 'designation', 'quantite', 'prix_declare'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantite' => 'integer', 'prix_declare' => 'integer'];
    }

    /** @return BelongsTo<LigneRemise, $this> */
    public function ligneRemise(): BelongsTo
    {
        return $this->belongsTo(LigneRemise::class, 'ligne_remise_id');
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'etudiant_id')->withTrashed();
    }

    /** @return BelongsTo<Composant, $this> */
    public function composant(): BelongsTo
    {
        return $this->belongsTo(Composant::class, 'composant_id');
    }
}
