<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;

/** Informe l'utilisateur que son compte est actif (e-mail + notification interne). */
class CompteActive extends NotificationInterne
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    protected function titre(): string
    {
        return 'Votre compte est actif';
    }

    protected function message(): string
    {
        return 'Bienvenue sur EPOTracer ! Votre compte a été activé.';
    }

    protected function icone(): string
    {
        return 'circle-check';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('EPOTracer — Votre compte est actif')
            ->greeting('Bonjour'.($notifiable instanceof Utilisateur ? ' '.$notifiable->prenom : '').',')
            ->line('Votre compte EPOTracer est maintenant actif. Vous pouvez vous connecter.')
            ->action('Se connecter', config('app.frontend_url').'/connexion')
            ->salutation('L\'équipe EPOTracer');
    }
}
