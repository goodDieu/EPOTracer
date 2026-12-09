<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * E-mail d'invitation d'un compte créé par l'administration.
 * Il ne contient jamais le mot de passe : celui-ci est communiqué par l'administration.
 */
class InvitationCompte extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Utilisateur $notifiable): MailMessage
    {
        $expiration = $notifiable->mot_de_passe_expire_le !== null
            ? Carbon::parse($notifiable->mot_de_passe_expire_le)->translatedFormat('j F Y')
            : null;

        return (new MailMessage)
            ->subject('EPOTracer — Votre compte a été créé')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('L\'administration vous a créé un compte EPOTracer ('.$notifiable->type_profil->libelle().').')
            ->line('Connectez-vous avec votre adresse e-mail et le mot de passe provisoire communiqué par l\'administration. Vous choisirez ensuite votre propre mot de passe.')
            ->action('Se connecter', config('app.frontend_url').'/connexion')
            ->line($expiration ? "Le mot de passe provisoire est valable jusqu'au {$expiration}." : '')
            ->salutation('L\'équipe EPOTracer');
    }
}
