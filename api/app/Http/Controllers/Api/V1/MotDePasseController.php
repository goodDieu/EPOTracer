<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ChangerMotDePasse;
use App\Actions\Auth\EnvoyerLienReinitialisation;
use App\Actions\Auth\ReinitialiserMotDePasse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\EmailRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;

class MotDePasseController extends Controller
{
    public function oublie(EmailRequest $request, EnvoyerLienReinitialisation $envoyer): JsonResponse
    {
        $envoyer($request->string('email')->value());

        return response()->json([
            'message' => 'Si un compte correspond à cette adresse, un lien de réinitialisation vient d\'être envoyé.',
        ]);
    }

    public function reinitialiser(ResetPasswordRequest $request, ReinitialiserMotDePasse $reinitialiser): JsonResponse
    {
        $reinitialiser(
            $request->string('email')->value(),
            $request->string('token')->value(),
            $request->string('password')->value(),
        );

        return response()->json(['message' => 'Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.']);
    }

    public function changer(ChangePasswordRequest $request, ChangerMotDePasse $changer): UtilisateurResource
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();

        return (new UtilisateurResource($changer($utilisateur, $request->string('password')->value())))
            ->additional(['message' => 'Votre mot de passe a été modifié.']);
    }
}
