<?php

namespace App\Models;

use App\Enums\StatutExport;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $utilisateur_id
 * @property string $type
 * @property string $format
 * @property array<string, mixed> $filtres
 * @property StatutExport $statut
 * @property string|null $nom
 * @property string|null $chemin
 * @property int|null $lignes
 * @property string|null $erreur
 * @property Carbon|null $termine_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Utilisateur $utilisateur
 */
class Export extends Model
{
    use HasUuids;

    protected $table = 'exports';

    /** @var list<string> */
    protected $fillable = ['utilisateur_id', 'type', 'format', 'filtres', 'statut', 'nom', 'chemin', 'lignes', 'erreur', 'termine_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['filtres' => 'array', 'statut' => StatutExport::class, 'lignes' => 'integer', 'termine_le' => 'datetime'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id')->withTrashed();
    }
}
