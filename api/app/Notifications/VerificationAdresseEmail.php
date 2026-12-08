<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerificationAdresseEmail extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(Utilisateur $notifiable): string
    {
        return URL::temporarySignedRoute('v1.auth.verify-email', now()->addMinutes(60 * 24), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);
    }

    public function toMail(Utilisateur $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('EPOTracer — Confirmez votre adresse e-mail')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Merci de confirmer votre adresse e-mail pour finaliser la création de votre compte EPOTracer.')
            ->action('Confirmer mon adresse', $this->url($notifiable))
            ->line('Ce lien est valable 24 heures.')
            ->salutation('L\'équipe EPOTracer');
    }
}
