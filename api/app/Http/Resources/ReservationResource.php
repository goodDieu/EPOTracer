<?php

namespace App\Http\Resources;

use App\Enums\StatutReservation;
use App\Models\Reservation;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reservation */
class ReservationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();
        $modele = $this->composant->modele ?? $this->lot?->modele;

        return [
            'id' => $this->id,
            'designation' => $modele?->designation,
            'identifiant' => $this->composant?->identifiant,
            'quantite' => $this->quantite,
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'origine' => $this->ligne_achat_id !== null ? 'Achat' : 'Stock',
            'expire_le' => $this->expire_le->toIso8601String(),
            'motif_annulation' => $this->motif_annulation,
            'projet' => ['id' => $this->projet->id, 'titre' => $this->projet->titre, 'equipe' => $this->projet->equipe->nom],
            'etudiant' => $this->etudiant->nom_complet,
            'date' => $this->created_at->toIso8601String(),
            'annulable' => $this->statut === StatutReservation::Active && $moi !== null
                && ($moi->id === $this->etudiant_id || $moi->estAdministrateur() || $moi->gereLaboratoire($this->projet->laboratoire_id)),
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['composant.modele', 'lot.modele', 'projet.equipe', 'etudiant'];
    }
}
