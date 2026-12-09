<?php

namespace App\Http\Resources;

use App\Enums\StatutListe;
use App\Models\AmendementListe;
use App\Models\LigneAchat;
use App\Models\ListeAchat;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin ListeAchat */
class ListeAchatResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();
        $brouillon = $this->statut === StatutListe::Brouillon;

        return [
            'id' => $this->id,
            'version' => $this->version,
            'type' => ['code' => $this->type->value, 'libelle' => $this->type->libelle()],
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'projet' => ['id' => $this->projet->id, 'titre' => $this->projet->titre, 'equipe' => $this->projet->equipe->nom, 'equipe_id' => $this->projet->equipe_id,
                'laboratoire' => $this->projet->laboratoire?->nom, 'type_projet' => $this->projet->type_projet->value],
            'redacteur' => $this->redacteur?->nom_complet,
            'agent' => $this->agent?->nom_complet,
            'soumise_le' => $this->soumise_le?->toIso8601String(),
            'decidee_le' => $this->decidee_le?->toIso8601String(),
            'motif_rejet' => $this->motif_rejet,
            'commentaire_csaf' => $this->commentaire_csaf,
            'total_estime' => $this->total_estime,
            'total_valide' => $this->total_valide,
            'transmise' => $this->whenLoaded('transmission', fn (): bool => $this->getRelation('transmission') !== null, false),
            'lignes' => $this->whenLoaded('lignes', fn () => $this->lignes->sortBy('position')->map(fn (LigneAchat $l): array => [
                'id' => $l->id,
                'designation' => $l->designation,
                'modele' => $l->modele ? ['id' => $l->modele->id, 'designation' => $l->modele->designation] : null,
                'quantite_demandee' => $l->quantite_demandee,
                'quantite_accordee' => $l->quantite_accordee,
                'prix_unitaire' => $l->prix_unitaire,
                'total' => $l->quantite_demandee * $l->prix_unitaire,
                'total_accorde' => $l->quantite_accordee !== null ? $l->quantite_accordee * $l->prix_unitaire : null,
                'justification' => $l->justification,
                'statut' => ['code' => $l->statut->value, 'libelle' => $l->statut->libelle()],
                'motif_refus' => $l->motif_refus,
            ])->values()),
            'amendements' => $this->whenLoaded('amendements', fn () => $this->amendements->map(fn (AmendementListe $a): array => [
                'motif' => $a->motif, 'agent' => $a->agent?->nom_complet, 'date' => $a->created_at->toIso8601String(), 'avant' => $a->avant, 'apres' => $a->apres,
            ])->values()),
            'permissions' => [
                'modifier' => $brouillon && $moi !== null && Gate::forUser($moi)->allows('piloter', $this->projet),
                'decider' => $this->statut === StatutListe::Soumise && $moi?->estCsaf() === true,
                'transmettre' => in_array($this->statut, [StatutListe::Validee, StatutListe::Ajustee], true) && $moi?->estCsaf() === true
                    && ! $this->transmission()->exists(),
            ],
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['projet.equipe', 'projet.laboratoire', 'redacteur', 'agent', 'lignes.modele', 'amendements.agent', 'transmission'];
    }
}
