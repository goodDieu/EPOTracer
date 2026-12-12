<?php

namespace App\Http\Resources\Admin;

use App\Models\AnneeAcademique;
use App\Models\Etablissement;
use App\Models\Utilisateur;
use App\Support\Demo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Etablissement */
class EtablissementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $annee = AnneeAcademique::ouverte();

        return [
            'nom' => $this->nom,
            'sigle' => $this->sigle,
            'ministere' => $this->ministere,
            'secretariat' => $this->secretariat,
            'direction' => $this->direction,
            'direction_adjointe' => $this->direction_adjointe,
            'pays' => $this->pays,
            'devise' => $this->devise,
            'ville' => $this->ville,
            'email_expediteur' => $this->email_expediteur,
            'nom_expediteur' => $this->nom_expediteur,
            'logo_url' => $this->logo_chemin ? '/api/v1/etablissement/logo?v='.$this->updated_at?->timestamp : null,
            'annee_ouverte' => $annee?->libelle,
            // Mode démonstration : comptes de démo affichés sur la page de connexion (jamais le mot de passe),
            // seulement ceux qui existent vraiment (démo chargée), pour ne jamais proposer un compte introuvable.
            'comptes_demo' => Demo::autorisee() ? $this->comptesDemo() : [],
        ];
    }

    /** @return list<array{role: string, email: string}> */
    private function comptesDemo(): array
    {
        $comptes = [
            ['role' => 'Administration', 'email' => Demo::adresse('admin@epotracer.local')],
            ['role' => 'Étudiant (chef d\'équipe)', 'email' => Demo::adresse('etudiant@epotracer.local')],
            ['role' => 'Enseignant, chef de département', 'email' => Demo::adresse('enseignant@epotracer.local')],
            ['role' => 'CSAF', 'email' => Demo::adresse('csaf@epotracer.local')],
            ['role' => 'Laboratoire', 'email' => Demo::adresse('labo@epotracer.local')],
            ['role' => 'Entreprise', 'email' => Demo::adresse('entreprise@epotracer.local')],
        ];
        $existants = Utilisateur::whereIn('email', array_column($comptes, 'email'))->pluck('email')->all();

        return array_values(array_filter($comptes, fn (array $c): bool => in_array($c['email'], $existants, true)));
    }
}
