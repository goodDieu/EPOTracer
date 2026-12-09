<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Equipes\GestionEquipes;
use App\Enums\StatutEquipe;
use App\Enums\StatutMembre;
use App\Http\Controllers\Controller;
use App\Models\MembreEquipe;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Invitations reçues par l'étudiant connecté. */
class InvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $moi = $this->utilisateur($request);
        $invitations = MembreEquipe::with(['equipe.membres.etudiant', 'equipe.classe', 'invitePar'])
            ->where('etudiant_id', $moi->id)
            ->where('statut', StatutMembre::EnAttente)
            ->whereHas('equipe', fn ($q) => $q->where('statut', StatutEquipe::Active))
            ->latest()
            ->get();

        return response()->json(['data' => $invitations->map(fn (MembreEquipe $i): array => $this->formater($i))->values()]);
    }

    public function repondre(Request $request, MembreEquipe $membre, GestionEquipes $gestion): JsonResponse
    {
        $moi = $this->utilisateur($request);
        // Une invitation adressée à quelqu'un d'autre est introuvable.
        abort_unless($membre->etudiant_id === $moi->id, 404);
        $donnees = $request->validate(['accepter' => ['required', 'boolean']]);
        $accepter = (bool) $donnees['accepter'];

        $gestion->repondre($membre, $accepter, $moi);

        return response()->json([
            'message' => $accepter ? 'Bienvenue dans l\'équipe « '.$membre->equipe->nom.' » !' : 'Invitation refusée.',
            'data' => ['equipe_id' => $membre->equipe_id, 'accepte' => $accepter],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formater(MembreEquipe $invitation): array
    {
        return [
            'id' => $invitation->id,
            'equipe' => [
                'id' => $invitation->equipe->id,
                'nom' => $invitation->equipe->nom,
                'type_projet' => $invitation->equipe->type_projet->libelle(),
                'classe' => $invitation->equipe->classe?->nom,
                'membres' => $invitation->equipe->membres->map(fn (MembreEquipe $m): string => $m->etudiant->nom_complet)->values(),
            ],
            'invite_par' => $invitation->invitePar?->nom_complet,
            'envoyee_le' => $invitation->created_at->toIso8601String(),
        ];
    }

    private function utilisateur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}
