<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Support\Courriels\Courriel;
use App\Support\Courriels\EssaiEnvoi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Configuration d'envoi des e-mails (sans secret) et e-mail de test, réservés à l'administration. */
class CourrielController extends Controller
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => EssaiEnvoi::configuration()]);
    }

    public function tester(Request $request): JsonResponse
    {
        $donnees = $request->validate(['destinataire' => ['required', 'email', 'max:255']], [
            'destinataire.required' => 'Indiquez l\'adresse qui recevra l\'e-mail de test.',
            'destinataire.email' => 'Cette adresse e-mail n\'est pas valide.',
        ]);
        $admin = $request->user();
        assert($admin instanceof Utilisateur);

        $resultat = EssaiEnvoi::envoyer((string) $donnees['destinataire'], $admin->nom_complet);
        $this->journal->enregistrer(ActionAudit::TestCourriel, $admin, sujetLibelle: 'E-mail de test vers '.Courriel::masquer((string) $donnees['destinataire']), apres: [
            'service' => config('mail.default'),
            'envoye' => $resultat['envoye'],
        ]);

        return response()->json(['data' => $resultat]);
    }
}
