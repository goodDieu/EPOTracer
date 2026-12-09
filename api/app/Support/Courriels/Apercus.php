<?php

namespace App\Support\Courriels;

use App\Enums\StatutDemandeEntreprise;
use App\Enums\TypeProfil;
use App\Models\DemandeCompteEntreprise;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Notifications\CompteActive;
use App\Notifications\CourrielTest;
use App\Notifications\DecisionCompteEntreprise;
use App\Notifications\InscriptionEnregistree;
use App\Notifications\InvitationCompte;
use App\Notifications\InvitationEquipeRecue;
use App\Notifications\MotDePasseModifie;
use App\Notifications\ReinitialisationMotDePasse;
use App\Notifications\SujetNotification;
use App\Notifications\VerificationAdresseEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Aperçus des e-mails avec des données fictives (rien n'est enregistré ni envoyé).
 * Servent à la page de développement /dev/courriels et à la commande app:apercus-courriels.
 */
final class Apercus
{
    /**
     * @return array<string, array{titre: string, message: MailMessage}>
     */
    public static function tous(): array
    {
        $etudiante = self::utilisateur('Awa', 'Ouédraogo', TypeProfil::Etudiant);
        $enseignant = self::utilisateur('Issa', 'Kaboré', TypeProfil::Enseignant);
        $representant = self::utilisateur('Mariam', 'Traoré', TypeProfil::Entreprise);
        $equipe = new Equipe(['nom' => 'Les Bâtisseurs']);
        $sujet = new Sujet(['titre' => 'Station météo connectée pour le suivi agricole']);
        $demande = new DemandeCompteEntreprise(['statut' => StatutDemandeEntreprise::Validee]);
        $demande->setRelation('entreprise', new Entreprise(['raison_sociale' => 'SahelTech SARL']));

        return [
            'invitation-compte' => ['titre' => 'Compte créé par l\'administration', 'message' => (new InvitationCompte)->toMail($enseignant)],
            'confirmation-adresse' => ['titre' => 'Confirmation de l\'adresse e-mail', 'message' => (new VerificationAdresseEmail)->toMail($etudiante)],
            'inscription-enregistree' => ['titre' => 'Inscription en attente d\'activation', 'message' => (new InscriptionEnregistree)->toMail($etudiante)],
            'compte-actif' => ['titre' => 'Compte activé', 'message' => (new CompteActive)->toMail($etudiante)],
            'reinitialisation' => ['titre' => 'Réinitialisation du mot de passe', 'message' => (new ReinitialisationMotDePasse('jeton-fictif'))->toMail($etudiante)],
            'mot-de-passe-modifie' => ['titre' => 'Alerte : mot de passe modifié', 'message' => (new MotDePasseModifie(now()->toIso8601String(), '102.180.12.4', 'Chrome sur Android'))->toMail($etudiante)],
            'compte-entreprise' => ['titre' => 'Compte partenaire validé', 'message' => (new DecisionCompteEntreprise($demande))->toMail($representant)],
            'invitation-equipe' => ['titre' => 'Invitation dans une équipe', 'message' => (new InvitationEquipeRecue($equipe, $enseignant))->toMail($etudiante)],
            'decision-sujet' => ['titre' => 'Décision sur un sujet', 'message' => (new SujetNotification($sujet, 'Sujet accepté', 'Votre sujet « '.$sujet->titre.' » a été accepté par le département.', '/mes-sujets'))->toMail($enseignant)],
            'rencontre' => ['titre' => 'Réunion planifiée', 'message' => (new Alerte('Réunion planifiée', 'Point d\'avancement le 12 décembre à 10 h, salle B12, avec '.$enseignant->nom_complet.'.', '/reunions', 'calendar-clock'))->toMail($etudiante)],
            'export-pret' => ['titre' => 'Export prêt', 'message' => (new Alerte('Export prêt', '« Comptes utilisateurs » (812 lignes) est prêt à être téléchargé.', '/exports', 'file-down'))->toMail($enseignant)],
            'test' => ['titre' => 'E-mail de test', 'message' => (new CourrielTest('l\'administrateur'))->toMail($enseignant)],
        ];
    }

    private static function utilisateur(string $prenom, string $nom, TypeProfil $profil): Utilisateur
    {
        $utilisateur = new Utilisateur;
        $utilisateur->forceFill([
            'id' => (string) Str::uuid(),
            'prenom' => $prenom,
            'nom' => $nom,
            'email' => mb_strtolower($prenom).'@exemple.bf',
            'type_profil' => $profil,
            'mot_de_passe_expire_le' => now()->addDays(7),
        ]);

        return $utilisateur;
    }
}
