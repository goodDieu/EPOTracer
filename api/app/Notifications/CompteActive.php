<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;

/** Informe l'utilisateur que son compte est actif (e-mail toujours envoyé + notification interne). */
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
        $profil = $notifiable instanceof Utilisateur ? ' ('.mb_strtolower($notifiable->type_profil->libelle()).')' : '';

        return Courriel::nouveau($notifiable, 'Votre compte est actif')
            ->line('Bonne nouvelle : votre compte EPOTracer'.$profil.' est maintenant actif.')
            ->line('Connectez-vous avec votre adresse e-mail et le mot de passe que vous avez choisi.')
            ->action('Se connecter', Courriel::lien('/connexion'))
            ->line('Pensez à régler vos préférences, notamment la copie de vos notifications par e-mail.');
    }
}
