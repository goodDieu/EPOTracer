<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\Request;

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
        ], ['telephone.regex' => 'Numéro de téléphone invalide (chiffres, espaces et « + » uniquement).']);
        $avant = $utilisateur->only(array_keys($donnees));
        $utilisateur->forceFill($donnees)->save();
        $journal->modification(ActionAudit::ModificationProfil, $utilisateur, $utilisateur, $avant);

        return new UtilisateurResource($utilisateur->refresh());
    }
}
