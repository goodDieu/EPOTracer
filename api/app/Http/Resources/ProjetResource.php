<?php

namespace App\Http\Resources;

use App\Models\Encadrement;
use App\Models\MembreEquipe;
use App\Models\Projet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Projet */
class ProjetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle(), 'avancement' => $this->statut->avancement()],
            'type_projet' => ['code' => $this->type_projet->value, 'libelle' => $this->type_projet->libelle()],
            'mode_affectation' => ['code' => $this->mode_affectation->value, 'libelle' => $this->mode_affectation->libelle()],
            'motif_exception' => $this->motif_exception,
            'annee' => $this->annee->libelle,
            'departement' => ['id' => $this->departement->id, 'nom' => $this->departement->nom],
            'equipe' => [
                'id' => $this->equipe->id,
                'nom' => $this->equipe->nom,
                'classe' => $this->equipe->classe?->nom,
                'membres' => $this->equipe->membres->map(fn (MembreEquipe $m): array => [
                    'id' => $m->etudiant_id,
                    'nom_complet' => $m->etudiant->nom_complet,
                    'role' => $m->role?->libelle(),
                ])->values(),
            ],
            'sujet' => ['id' => $this->sujet->id, 'origine' => $this->sujet->libelleOrigine()],
            'encadrants' => $this->sujet->encadrements->map(fn (Encadrement $e): array => [
                'id' => $e->enseignant_id,
                'nom_complet' => $e->enseignant->nom_complet,
                'role' => $e->role->libelle(),
            ])->values(),
            'laboratoire' => $this->laboratoire ? ['id' => $this->laboratoire->id, 'nom' => $this->laboratoire->nom] : null,
            'entreprise' => $this->entrepriseParrain?->raison_sociale,
            'projet_source' => $this->projetSource ? ['id' => $this->projetSource->id, 'titre' => $this->projetSource->titre] : null,
            'aucun_achat_necessaire' => $this->aucun_achat_necessaire,
            'date_affectation' => $this->date_affectation->toDateString(),
            'publie_base_connaissances' => $this->publie_base_connaissances,
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['annee', 'departement', 'equipe.classe', 'equipe.membres.etudiant', 'sujet.proposant', 'sujet.equipe', 'sujet.entreprise',
            'sujet.encadrements.enseignant', 'laboratoire', 'entrepriseParrain', 'projetSource'];
    }
}
