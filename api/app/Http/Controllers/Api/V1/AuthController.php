<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ConnecterUtilisateur;
use App\Actions\Auth\DeconnecterUtilisateur;
use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UtilisateurResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(LoginRequest $request, ConnecterUtilisateur $connecter): UtilisateurResource
    {
        // Authentification par cookie de session : la requête doit venir de la SPA (domaine « stateful »).
        if (! $request->hasSession()) {
            throw new ApiException(
                'La connexion doit se faire depuis l\'application EPOTracer.',
                CodeErreur::AccesRefuse,
                400,
            );
        }

        return new UtilisateurResource($connecter($request->string('email')->value(), $request->string('password')->value()));
    }

    public function logout(Request $request, DeconnecterUtilisateur $deconnecter): JsonResponse
    {
        $deconnecter($request);

        return response()->json(['message' => 'Vous êtes déconnecté.']);
    }
}
