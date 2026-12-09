<?php

namespace App\Actions\Inscription;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\StatutDemandeEntreprise;
use App\Enums\TypeProfil;
use App\Models\DemandeCompteEntreprise;
use App\Models\Entreprise;
use App\Models\RepresentantEntreprise;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;

/**
 * Demande de compte partenaire : le représentant confirme son e-mail,
 * puis le chef du département choisi valide la demande.
 */
class DemanderCompteEntreprise
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function __invoke(array $donnees): DemandeCompteEntreprise
    {
        $demande = DB::transaction(function () use ($donnees): DemandeCompteEntreprise {
            $representant = new Utilisateur;
            $representant->forceFill([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'],
                'email' => $donnees['email'],
                'telephone' => $donnees['telephone'] ?? null,
                'password' => $donnees['password'],
                'type_profil' => TypeProfil::Entreprise,
                'statut' => StatutCompte::EnAttenteConfirmation,
            ])->save();

            $entreprise = Entreprise::create([
                'raison_sociale' => $donnees['raison_sociale'],
                'secteur_activite' => $donnees['secteur_activite'] ?? null,
                'adresse' => $donnees['adresse'] ?? null,
                'ville' => $donnees['ville'] ?? null,
                'pays' => $donnees['pays'] ?? null,
                'telephone' => $donnees['telephone_entreprise'] ?? null,
                'email' => $donnees['email_entreprise'] ?? null,
                'site_web' => $donnees['site_web'] ?? null,
            ]);

            RepresentantEntreprise::create([
                'utilisateur_id' => $representant->id,
                'entreprise_id' => $entreprise->id,
                'poste' => $donnees['poste'] ?? null,
            ]);

            $demande = DemandeCompteEntreprise::create([
                'entreprise_id' => $entreprise->id,
                'representant_id' => $representant->id,
                'departement_id' => $donnees['departement_id'],
                'statut' => StatutDemandeEntreprise::EnAttente,
            ]);

            $this->journal->enregistrer(ActionAudit::DemandeCompteEntreprise, $representant, $entreprise);

            return $demande;
        });

        $demande->representant->sendEmailVerificationNotification();

        return $demande;
    }
}
