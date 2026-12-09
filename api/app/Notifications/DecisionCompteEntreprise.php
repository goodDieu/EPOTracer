<?php

namespace App\Notifications;

use App\Enums\StatutDemandeEntreprise;
use App\Models\DemandeCompteEntreprise;
use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DecisionCompteEntreprise extends Notification
{
    public function __construct(public readonly DemandeCompteEntreprise $demande) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Utilisateur $notifiable): MailMessage
    {
        $message = (new MailMessage)->greeting('Bonjour '.$notifiable->prenom.',')->salutation('L\'équipe EPOTracer');

        if ($this->demande->statut === StatutDemandeEntreprise::Validee) {
            return $message->subject('EPOTracer — Compte partenaire validé')
                ->line('Le compte de '.$this->demande->entreprise->raison_sociale.' a été validé. Vous pouvez vous connecter.')
                ->action('Se connecter', config('app.frontend_url').'/connexion');
        }

        return $message->subject('EPOTracer — Demande de compte partenaire')
            ->line('Votre demande de compte pour '.$this->demande->entreprise->raison_sociale.' n\'a pas été retenue.')
            ->line('Motif : '.($this->demande->motif_refus ?? 'non précisé'));
    }
}
