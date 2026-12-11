<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Support\Hierarchie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\ValidationException;

class MoiController extends Controller
{
    public function show(Request $request): UtilisateurResource
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();

        return new UtilisateurResource($utilisateur);
    }

    /** Mise à jour de son propre profil (nom, prénom, téléphone) ; l'adresse électronique reste gérée par l'administration. */
    public function update(Request $request, JournalAuditService $journal): UtilisateurResource
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();
        $donnees = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:100'],
            'prenom' => ['sometimes', 'required', 'string', 'max:100'],
            'telephone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[+0-9 ().-]{6,30}$/'],
            // Étudiant pas encore rattaché à une classe : il complète lui-même département, filière puis classe.
            // Une fois la classe fixée, seule l'administration peut changer ce rattachement.
            'departement_id' => ['sometimes', 'nullable', 'uuid', 'exists:departements,id'],
            'filiere_id' => ['sometimes', 'nullable', 'uuid', 'exists:filieres,id'],
            'classe_id' => ['sometimes', 'nullable', 'uuid', 'exists:classes,id'],
        ], ['telephone.regex' => 'Numéro de téléphone invalide (chiffres, espaces et « + » uniquement).']);

        $rattachement = array_intersect_key($donnees, array_flip(['departement_id', 'filiere_id', 'classe_id']));
        $donnees = array_diff_key($donnees, $rattachement);
        if ($rattachement !== []) {
            $etudiant = $utilisateur->etudiant;
            if ($etudiant === null) {
                throw ValidationException::withMessages(['departement_id' => 'Seul un étudiant complète son rattachement.']);
            }
            if ($etudiant->classe_id !== null) {
                throw ValidationException::withMessages(['classe_id' => 'Votre classe est déjà fixée : adressez-vous à la scolarité pour la changer.']);
            }
            $rattachement += $etudiant->only(['departement_id', 'filiere_id', 'classe_id']);
            $validateur = ValidatorFacade::make([], []);
            Hierarchie::verifier($validateur, $rattachement['departement_id'], $rattachement['filiere_id'], $rattachement['classe_id']);
            if ($validateur->errors()->isNotEmpty()) {
                throw new ValidationException($validateur);
            }
            $avantEtudiant = $etudiant->only(array_keys($rattachement));
            $etudiant->forceFill($rattachement)->save();
            $journal->modification(ActionAudit::ModificationProfil, $utilisateur, $etudiant, $avantEtudiant);
        }

        if ($donnees !== []) {
            $avant = $utilisateur->only(array_keys($donnees));
            $utilisateur->forceFill($donnees)->save();
            $journal->modification(ActionAudit::ModificationProfil, $utilisateur, $utilisateur, $avant);
        }

        return new UtilisateurResource($utilisateur->refresh());
    }
}
