<?php

namespace App\Models;

use App\Contracts\Libellable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ressource d'un projet antérieur (archive) ou d'un projet publié d'EPOTracer : fichier privé ou lien.
 *
 * @property string $id
 * @property string|null $archive_id
 * @property string|null $projet_id
 * @property string $type
 * @property string $libelle
 * @property string|null $url
 * @property string|null $chemin
 * @property string|null $format_mime
 * @property int|null $taille_octets
 * @property string|null $ajoute_par_id
 * @property Carbon $created_at
 * @property-read ProjetArchive|null $archive
 * @property-read Projet|null $projet
 * @property-read Utilisateur|null $ajoutePar
 */
class RessourceProjet extends Model implements Libellable
{
    use HasUuids;

    public const FICHIER = 'FICHIER';

    public const LIEN = 'LIEN';

    protected $table = 'ressources_projets';

    /** @var list<string> */
    protected $fillable = ['archive_id', 'projet_id', 'type', 'libelle', 'url', 'chemin', 'format_mime', 'taille_octets', 'ajoute_par_id'];

    /** @var list<string> */
    protected $hidden = ['chemin'];

    /** @return BelongsTo<ProjetArchive, $this> */
    public function archive(): BelongsTo
    {
        return $this->belongsTo(ProjetArchive::class, 'archive_id')->withTrashed();
    }

    /** @return BelongsTo<Projet, $this> */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function ajoutePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'ajoute_par_id')->withTrashed();
    }

    public function libelleAudit(): string
    {
        return 'Ressource · '.$this->libelle;
    }
}
