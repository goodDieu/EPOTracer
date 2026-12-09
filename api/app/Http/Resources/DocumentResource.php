<?php

namespace App\Http\Resources;

use App\Models\AvisDocument;
use App\Models\Document;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
class DocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Utilisateur|null $moi */
        $moi = $request->user();

        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'type' => ['code' => $this->type->value, 'libelle' => $this->type->libelle()],
            'format' => $this->format_mime,
            'taille' => $this->taille_octets,
            'depose_par' => $this->deposePar?->nom_complet,
            'depose_le' => $this->created_at->toIso8601String(),
            'projet' => ['id' => $this->projet->id, 'titre' => $this->projet->titre, 'equipe' => $this->projet->equipe->nom],
            'avis' => $this->avis->map(fn (AvisDocument $a): array => [
                'enseignant' => $a->enseignant->nom_complet,
                'critique' => $a->critique,
                'remarques' => $a->remarques,
                'suggestions' => $a->suggestions,
                'date' => $a->updated_at->toIso8601String(),
                'moi' => $moi?->id === $a->enseignant_id,
            ])->values(),
            'supprimable' => $moi?->id === $this->depose_par_id && $this->avis->isEmpty(),
            'partage_entreprise' => $this->acces->isNotEmpty(),
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['projet.equipe', 'deposePar', 'avis.enseignant', 'acces'];
    }
}
