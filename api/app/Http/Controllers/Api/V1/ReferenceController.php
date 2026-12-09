<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Filiere;
use App\Models\Institut;
use App\Models\Laboratoire;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Listes courtes (id + libellé) pour les menus déroulants.
 */
class ReferenceController extends Controller
{
    /** Départements : public, pour les formulaires d'inscription. */
    public function departements(): JsonResponse
    {
        return $this->options(Departement::orderBy('nom')->get(['id', 'nom']));
    }

    public function instituts(): JsonResponse
    {
        return $this->options(Institut::orderBy('nom')->get(['id', 'nom']));
    }

    public function filieres(Request $request): JsonResponse
    {
        $requete = Filiere::orderBy('nom');
        if ($request->filled('departement_id')) {
            $requete->where('departement_id', $request->query('departement_id'));
        }

        return $this->options($requete->get(['id', 'nom']));
    }

    public function classes(Request $request): JsonResponse
    {
        $requete = Classe::orderBy('nom');
        if ($request->filled('departement_id')) {
            $requete->where('departement_id', $request->query('departement_id'));
        }

        return $this->options($requete->get(['id', 'nom']));
    }

    public function laboratoires(): JsonResponse
    {
        return $this->options(Laboratoire::orderBy('nom')->get(['id', 'nom']));
    }

    /** Enseignants actifs du département de l'utilisateur (composition d'un jury, désignation d'un encadrant). */
    public function enseignants(Request $request): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();
        abort_unless(in_array($moi->type_profil, [TypeProfil::Enseignant, TypeProfil::Administrateur], true), 403);
        $departement = $moi->departementDirigeId() ?? $moi->departementId() ?? $request->query('departement_id');
        $requete = Utilisateur::where('type_profil', TypeProfil::Enseignant)->where('statut', StatutCompte::Actif)->orderBy('nom')->orderBy('prenom');
        if ($departement !== null) {
            $requete->whereHas('enseignant', fn (Builder $q) => $q->where('departement_id', $departement));
        }

        return response()->json(['data' => $requete->limit(500)->get()
            ->map(fn (Utilisateur $u): array => ['id' => $u->id, 'libelle' => $u->nom_complet])->values()]);
    }

    /** Personnes actives d'un profil (ex. enseignants d'un département pour désigner un chef). */
    public function personnes(Request $request): JsonResponse
    {
        $request->validate(['profil' => ['required', 'in:ENSEIGNANT,RESPONSABLE_LABORATOIRE,ETUDIANT,CSAF,ADMINISTRATEUR']]);
        $requete = Utilisateur::where('type_profil', $request->query('profil'))->where('statut', StatutCompte::Actif)->orderBy('nom')->orderBy('prenom');
        if ($request->filled('departement_id') && $request->query('profil') === TypeProfil::Enseignant->value) {
            $requete->whereHas('enseignant', fn (Builder $q) => $q->where('departement_id', $request->query('departement_id')));
        }

        return response()->json(['data' => $requete->limit(500)->get()
            ->map(fn (Utilisateur $u): array => ['id' => $u->id, 'libelle' => $u->nom_complet])->values()]);
    }

    /**
     * @template TModel of Model
     *
     * @param  EloquentCollection<int, TModel>  $elements
     */
    private function options(EloquentCollection $elements): JsonResponse
    {
        return response()->json(['data' => $elements->map(fn ($e): array => ['id' => $e->getKey(), 'libelle' => $e->getAttribute('nom')])->values()]);
    }
}
