<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Préférences de chaque utilisateur, conservées côté serveur (thème, langue, densité, menu, notifications). */
class PreferencesController extends Controller
{
    /** @var array<string, mixed> */
    public const DEFAUTS = ['theme' => 'systeme', 'langue' => 'fr', 'densite' => 'confortable', 'menu_replie' => false, 'notifications_courriel' => false, 'son_notifications' => false];

    public function show(Request $request): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();

        return response()->json(['data' => [...self::DEFAUTS, ...($moi->preferences ?? [])]]);
    }

    public function update(Request $request, JournalAuditService $journal): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $request->user();
        $donnees = $request->validate([
            'theme' => ['sometimes', 'in:clair,sombre,systeme'],
            'langue' => ['sometimes', 'in:fr'],
            'densite' => ['sometimes', 'in:confortable,compacte'],
            'menu_replie' => ['sometimes', 'boolean'],
            'notifications_courriel' => ['sometimes', 'boolean'],
            'son_notifications' => ['sometimes', 'boolean'],
        ], ['langue.in' => 'Seul le français est disponible pour le moment.']);
        $avant = [...self::DEFAUTS, ...($moi->preferences ?? [])];
        $apres = [...$avant, ...$donnees];
        $moi->forceFill(['preferences' => $apres])->save();
        $journal->enregistrer(ActionAudit::ModificationPreferences, $moi, $moi, avant: array_diff_assoc($avant, $apres), apres: array_diff_assoc($apres, $avant));

        return response()->json(['message' => 'Préférences enregistrées.', 'data' => $apres]);
    }
}
