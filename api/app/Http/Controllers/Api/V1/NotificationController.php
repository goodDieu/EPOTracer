<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Utilisateur;
use App\Support\Listes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** Notifications internes de l'utilisateur connecté. */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $requete = $this->utilisateur($request)->notifications();
        if ($request->boolean('non_lues')) {
            $requete->whereNull('read_at');
        }
        $page = $requete->paginate(Listes::parPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n): array => $this->formater($n))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'non_lues' => $this->utilisateur($request)->unreadNotifications()->count(),
            ],
        ]);
    }

    public function compteur(Request $request): JsonResponse
    {
        return response()->json(['data' => ['non_lues' => $this->utilisateur($request)->unreadNotifications()->count()]]);
    }

    public function marquerLue(Request $request, string $notification): JsonResponse
    {
        // Introuvable (404) si la notification appartient à quelqu'un d'autre.
        $trouvee = $this->utilisateur($request)->notifications()->whereKey($notification)->firstOrFail();
        $trouvee->markAsRead();

        return response()->json(['data' => $this->formater($trouvee)]);
    }

    public function toutMarquerLu(Request $request): JsonResponse
    {
        $this->utilisateur($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => 'Toutes les notifications sont marquées comme lues.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formater(DatabaseNotification $notification): array
    {
        /** @var array<string, string|null> $donnees */
        $donnees = $notification->data;

        return [
            'id' => $notification->id,
            'titre' => $donnees['titre'] ?? 'Notification',
            'message' => $donnees['message'] ?? '',
            'lien' => $donnees['lien'] ?? null,
            'icone' => $donnees['icone'] ?? 'bell',
            'categorie' => $donnees['categorie'] ?? 'information',
            'lue' => $notification->read_at !== null,
            'date' => $notification->created_at?->toIso8601String(),
        ];
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}
