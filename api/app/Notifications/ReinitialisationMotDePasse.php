<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReinitialisationMotDePasse extends Notification
{
    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(Utilisateur $notifiable): string
    {
        return config('app.frontend_url').'/reinitialiser-mot-de-passe?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
    }

    public function toMail(Utilisateur $notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('EPOTracer — Réinitialisation de votre mot de passe')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Vous avez demandé la réinitialisation du mot de passe de votre compte EPOTracer.')
            ->action('Choisir un nouveau mot de passe', $this->url($notifiable))
            ->line("Ce lien expire dans {$minutes} minutes.")
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez simplement ce message.')
            ->salutation('L\'équipe EPOTracer');
    }
}
