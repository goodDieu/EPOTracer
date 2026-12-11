<?php

namespace App\Actions\Inscription;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Etudiant;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;

/**
 * Inscription publique d'un étudiant : le compte attend la confirmation de l'adresse e-mail.
 */
class InscrireEtudiant
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array{ine: string, email: string, nom: string, prenom: string, password: string, telephone?: string|null, departement_id?: string|null, filiere_id?: string|null, classe_id?: string|null}  $donnees
     */
    public function __invoke(array $donnees): Utilisateur
    {
        $utilisateur = DB::transaction(function () use ($donnees): Utilisateur {
            $utilisateur = new Utilisateur;
            $utilisateur->forceFill([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'],
                'email' => $donnees['email'],
                'telephone' => $donnees['telephone'] ?? null,
                'password' => $donnees['password'],
                'type_profil' => TypeProfil::Etudiant,
                'statut' => StatutCompte::EnAttenteConfirmation,
            ])->save();

            Etudiant::create([
                'utilisateur_id' => $utilisateur->id,
                'ine' => mb_strtoupper(trim($donnees['ine'])),
                'departement_id' => $donnees['departement_id'] ?? null,
                'filiere_id' => $donnees['filiere_id'] ?? null,
                'classe_id' => $donnees['classe_id'] ?? null,
            ]);

            $this->journal->enregistrer(ActionAudit::InscriptionEtudiant, $utilisateur, $utilisateur);

            return $utilisateur;
        });

        $utilisateur->sendEmailVerificationNotification();

        return $utilisateur;
    }
}
