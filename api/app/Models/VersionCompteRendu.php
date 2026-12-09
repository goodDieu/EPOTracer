<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $compte_rendu_id
 * @property int $version
 * @property array<string, mixed> $contenu
 * @property string|null $redacteur_id
 * @property string|null $decision
 * @property string|null $commentaire_enseignant
 * @property string|null $examinateur_id
 * @property Carbon $soumis_le
 * @property Carbon|null $examine_le
 * @property-read Utilisateur|null $redacteur
 * @property-read Utilisateur|null $examinateur
 */
class VersionCompteRendu extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'versions_compte_rendu';

    /** @var list<string> */
    protected $fillable = ['compte_rendu_id', 'version', 'contenu', 'redacteur_id', 'soumis_le'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['contenu' => 'array', 'soumis_le' => 'datetime', 'examine_le' => 'datetime', 'version' => 'integer'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function redacteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'redacteur_id')->withTrashed();
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function examinateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'examinateur_id')->withTrashed();
    }
}
