<?php

namespace App\Models;

use App\Enums\StatutImport;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Import de la liste officielle analysé, en attente de confirmation.
 *
 * @property string $id
 * @property string $utilisateur_id
 * @property string $nom_fichier
 * @property string $format
 * @property StatutImport $statut
 * @property list<array<string, mixed>> $lignes
 * @property array<string, mixed> $resume
 * @property Carbon|null $confirme_le
 */
class ImportEtudiants extends Model
{
    use HasUuids;

    protected $table = 'imports_etudiants';

    /** @var list<string> */
    protected $fillable = ['utilisateur_id', 'nom_fichier', 'format', 'statut', 'lignes', 'resume'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['statut' => StatutImport::class, 'lignes' => 'array', 'resume' => 'array', 'confirme_le' => 'datetime'];
    }
}
