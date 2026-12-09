<?php

namespace App\Services;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Création, modification et suppression journalisées des données d'organisation.
 */
class GestionOrganisation
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @template TModel of Model
     *
     * @param  TModel  $modele
     * @param  array<string, mixed>  $donnees
     * @return TModel
     */
    public function creer(Model $modele, array $donnees, Utilisateur $acteur): Model
    {
        return DB::transaction(function () use ($modele, $donnees, $acteur): Model {
            $modele->fill($donnees)->save();
            $this->journal->enregistrer(ActionAudit::Creation, $acteur, $modele, apres: $donnees);

            return $modele;
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $modele
     * @param  array<string, mixed>  $donnees
     * @return TModel
     */
    public function modifier(Model $modele, array $donnees, Utilisateur $acteur): Model
    {
        return DB::transaction(function () use ($modele, $donnees, $acteur): Model {
            $avant = $modele->only(array_keys($donnees));
            $modele->fill($donnees)->save();
            $this->journal->modification(ActionAudit::Modification, $acteur, $modele, $avant);

            return $modele;
        });
    }

    /**
     * @param  array<string, int>  $dependances  libellé => nombre d'éléments rattachés
     */
    public function supprimer(Model $modele, Utilisateur $acteur, array $dependances = []): void
    {
        $bloquantes = array_filter($dependances);

        if ($bloquantes !== []) {
            $details = implode(', ', array_map(fn (string $libelle, int $n): string => "{$n} {$libelle}", array_keys($bloquantes), $bloquantes));

            throw new ApiException(
                "Suppression impossible : des éléments y sont encore rattachés ({$details}).",
                CodeErreur::Conflit,
                409,
            );
        }

        DB::transaction(function () use ($modele, $acteur): void {
            $this->journal->enregistrer(ActionAudit::Suppression, $acteur, $modele, avant: $modele->attributesToArray());
            $modele->delete();
        });
    }
}
