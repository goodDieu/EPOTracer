<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inscription\DemanderCompteEntreprise;
use App\Actions\Inscription\InscrireEtudiant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\InscriptionEntrepriseRequest;
use App\Http\Requests\Auth\InscriptionEtudiantRequest;
use Illuminate\Http\JsonResponse;

class InscriptionController extends Controller
{
    public function etudiant(InscriptionEtudiantRequest $request, InscrireEtudiant $inscrire): JsonResponse
    {
        /** @var array{ine: string, email: string, nom: string, prenom: string, password: string, telephone?: string|null} $donnees */
        $donnees = $request->validated();
        $inscrire($donnees);

        return response()->json([
            'message' => 'Compte créé. Un lien de confirmation valable 24 heures part dans quelques instants vers '.$donnees['email'].'. Pensez à regarder dans les indésirables ; sans nouvelles, demandez un nouveau lien depuis la page de connexion.',
        ], 201);
    }

    public function entreprise(InscriptionEntrepriseRequest $request, DemanderCompteEntreprise $demander): JsonResponse
    {
        $demander($request->validated());

        return response()->json([
            'message' => 'Demande enregistrée. Confirmez votre adresse e-mail : le département étudiera ensuite votre demande.',
        ], 201);
    }
}
