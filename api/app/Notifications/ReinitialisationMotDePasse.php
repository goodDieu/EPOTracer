<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use App\Support\Courriels\Courriel;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\Messages\MailMessage;

/** Lien de réinitialisation : le jeton est chiffré dans la file d'attente. */
class ReinitialisationMotDePasse extends CourrielTransactionnel implements ShouldBeEncrypted
{
    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    public function url(Utilisateur $notifiable): string
    {
        return config('app.frontend_url').'/reinitialiser-mot-de-passe?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        assert($notifiable instanceof Utilisateur);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return Courriel::nouveau($notifiable, 'Réinitialisation de votre mot de passe', 'Sécurité')
            ->line('Nous avons reçu une demande de réinitialisation du mot de passe de votre compte EPOTracer ('.$notifiable->email.').')
            ->action('Choisir un nouveau mot de passe', $this->url($notifiable))
            ->line("Ce lien ne fonctionne qu'une fois et expire dans {$minutes} minutes.")
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre mot de passe actuel reste valable.');
    }
}
