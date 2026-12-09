<?php

namespace App\Notifications;

use App\Enums\StatutDemandeEntreprise;
use App\Models\DemandeCompteEntreprise;
use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;

/** Décision sur une demande de compte partenaire, envoyée au représentant de l'entreprise. */
class DecisionCompteEntreprise extends CourrielTransactionnel
{
    public function __construct(public readonly DemandeCompteEntreprise $demande) {}

    public function toMail(object $notifiable): MailMessage
    {
        $entreprise = $this->demande->entreprise->raison_sociale;

        if ($this->demande->statut === StatutDemandeEntreprise::Validee) {
            return Courriel::nouveau($notifiable, 'Compte partenaire validé : '.$entreprise, 'Bienvenue')
                ->line('Le compte partenaire de '.$entreprise.' a été validé. Vous pouvez dès maintenant vous connecter à EPOTracer.')
                ->line('Vous pourrez proposer des sujets de projets tutorés, parrainer des projets et suivre l\'avancement des équipes.')
                ->action('Se connecter', Courriel::lien('/connexion'));
        }

        return Courriel::nouveau($notifiable, 'Votre demande de compte partenaire')
            ->line('Votre demande de compte partenaire pour '.$entreprise.' n\'a pas été retenue.')
            ->line('Motif : '.($this->demande->motif_refus ?: 'non précisé').'.')
            ->line('Pour toute question, rapprochez-vous du département concerné.');
    }
}
