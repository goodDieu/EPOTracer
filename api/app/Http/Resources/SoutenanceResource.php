<?php

namespace App\Http\Resources;

use App\Models\MembreJury;
use App\Models\Soutenance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Soutenance */
class SoutenanceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date_soutenance->toIso8601String(),
            'lieu' => $this->lieu,
            'statut' => ['code' => $this->statut->value, 'libelle' => $this->statut->libelle()],
            'motif_annulation' => $this->motif_annulation,
            'resultat' => $this->resultat,
            'note' => $this->note !== null ? (float) $this->note : null,
            'projet' => ['id' => $this->projet->id, 'titre' => $this->projet->titre, 'equipe' => $this->projet->equipe->nom, 'type_projet' => $this->projet->type_projet->value],
            'jury' => $this->jury->map(fn (MembreJury $m): array => [
                'id' => $m->enseignant_id, 'nom_complet' => $m->enseignant->nom_complet, 'role' => ['code' => $m->role->value, 'libelle' => $m->role->libelle()],
            ])->values(),
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['projet.equipe', 'jury.enseignant'];
    }
}
