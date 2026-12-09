<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ConfirmerAdresseEmail;
use App\Actions\Auth\RenvoyerEmailConfirmation;
use App\Enums\StatutCompte;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\EmailRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerificationEmailController extends Controller
{
    /**
     * Lien signé reçu par e-mail : répond en JSON pour un client API,
     * sinon redirige le navigateur vers la page dédiée de la SPA.
     */
    public function confirmer(Request $request, string $id, string $hash, ConfirmerAdresseEmail $confirmer): JsonResponse|RedirectResponse
    {
        $spa = config('app.frontend_url').'/email-confirme';

        try {
            $utilisateur = $confirmer($id, $hash);
        } catch (ApiException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect()->away($spa.'?etat=invalide');
        }

        $etat = $utilisateur->statut === StatutCompte::Actif ? 'actif' : 'attente';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $etat === 'actif'
                    ? 'Votre adresse e-mail est confirmée et votre compte est actif. Vous pouvez vous connecter.'
                    : 'Votre adresse e-mail est confirmée. Votre compte attend son activation par l\'administration.',
                'statut' => $utilisateur->statut->value,
                'etat' => $etat,
            ]);
        }

        return redirect()->away($spa.'?etat='.$etat);
    }

    public function renvoyer(EmailRequest $request, RenvoyerEmailConfirmation $renvoyer): JsonResponse
    {
        $renvoyer($request->string('email')->value());

        return response()->json([
            'message' => 'Si un compte non confirmé correspond à cette adresse, un nouveau lien vient d\'être envoyé.',
        ]);
    }
}
