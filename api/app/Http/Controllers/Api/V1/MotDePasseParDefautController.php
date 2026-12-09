<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Models\Administrateur;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Mot de passe par défaut de l'administrateur, attribué aux comptes qu'il crée.
 * Seul son hachage est conservé ; il n'est jamais renvoyé.
 */
class MotDePasseParDefautController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        Gate::authorize('administrer');
        $admin = $this->administrateur($request);

        return response()->json(['data' => [
            'defini' => $admin->mot_de_passe_par_defaut !== null,
            'defini_le' => $admin->mot_de_passe_par_defaut_defini_le?->toIso8601String(),
        ]]);
    }

    public function update(Request $request, JournalAuditService $journal): JsonResponse
    {
        Gate::authorize('administrer');
        $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::defaults()],
        ], ['current_password.current_password' => 'Votre mot de passe actuel est incorrect.']);

        $admin = $this->administrateur($request);
        $admin->forceFill([
            'mot_de_passe_par_defaut' => Hash::make((string) $request->input('password')),
            'mot_de_passe_par_defaut_defini_le' => now(),
        ])->save();

        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();
        $journal->enregistrer(ActionAudit::DefinitionMotDePasseParDefaut, $utilisateur, $utilisateur);

        return response()->json([
            'message' => 'Mot de passe par défaut enregistré. Il sera attribué aux prochains comptes que vous créerez.',
            'data' => ['defini' => true, 'defini_le' => $admin->mot_de_passe_par_defaut_defini_le?->toIso8601String()],
        ]);
    }

    private function administrateur(Request $request): Administrateur
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();

        return Administrateur::firstOrCreate(['utilisateur_id' => $utilisateur->id]);
    }
}
