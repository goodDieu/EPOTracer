<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\EtatPrototype;
use App\Enums\TypeProjet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Projet antérieur archivé : projet d'une année passée, mené avant EPOTracer (sans équipe ni comptes),
 * saisi ou importé par le chef de département ou l'administration pour la base de connaissances.
 *
 * @property string $id
 * @property string $departement_id
 * @property string|null $filiere_id
 * @property string|null $classe
 * @property string $annee
 * @property TypeProjet|null $type_projet
 * @property string|null $reference
 * @property string $titre
 * @property string $resume
 * @property string|null $objectifs
 * @property string|null $resultats
 * @property EtatPrototype|null $etat_prototype
 * @property string|null $difficultes
 * @property string|null $pistes_amelioration
 * @property list<string> $mots_cles
 * @property list<string> $etudiants
 * @property list<string> $encadrants
 * @property string|null $entreprise
 * @property list<array{designation: string, modele_id?: string|null}> $materiel
 * @property bool $publie
 * @property Carbon|null $publie_le
 * @property string|null $cree_par_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Departement $departement
 * @property-read Filiere|null $filiere
 * @property-read Collection<int, RessourceProjet> $ressources
 * @property-read Collection<int, Utilisateur> $encadrantsComptes
 */
class ProjetArchive extends Model implements Libellable
{
    use HasUuids, SoftDeletes;

    protected $table = 'projets_archives';

    /** @var list<string> */
    protected $fillable = [
        'departement_id', 'filiere_id', 'classe', 'annee', 'type_projet', 'reference', 'titre', 'resume', 'objectifs', 'resultats',
        'etat_prototype', 'difficultes', 'pistes_amelioration', 'mots_cles', 'etudiants', 'encadrants', 'entreprise', 'materiel',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type_projet' => TypeProjet::class,
            'etat_prototype' => EtatPrototype::class,
            'mots_cles' => 'array',
            'etudiants' => 'array',
            'encadrants' => 'array',
            'materiel' => 'array',
            'publie' => 'boolean',
            'publie_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Filiere, $this> */
    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    /** @return HasMany<RessourceProjet, $this> */
    public function ressources(): HasMany
    {
        return $this->hasMany(RessourceProjet::class, 'archive_id');
    }

    /** @return BelongsToMany<Utilisateur, $this> */
    public function encadrantsComptes(): BelongsToMany
    {
        return $this->belongsToMany(Utilisateur::class, 'encadrants_archives', 'archive_id', 'enseignant_id');
    }

    /**
     * Rubriques à compléter pour une fiche utile à l'équipe suivante.
     *
     * @return list<string>
     */
    public function rubriquesManquantes(): array
    {
        $manquantes = [];
        foreach ([
            'mots_cles' => $this->mots_cles === [], 'etudiants' => $this->etudiants === [], 'etat_prototype' => $this->etat_prototype === null,
            'difficultes' => blank($this->difficultes), 'pistes_amelioration' => blank($this->pistes_amelioration),
            'ressources' => ($this->ressources_count ?? $this->ressources()->count()) === 0,
        ] as $rubrique => $manque) {
            if ($manque) {
                $manquantes[] = $rubrique;
            }
        }

        return $manquantes;
    }

    public function libelleAudit(): string
    {
        return 'Projet antérieur · '.$this->titre.' ('.$this->annee.')';
    }
}
