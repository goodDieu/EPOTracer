<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

class VerificationAdresseEmail extends CourrielTransactionnel
{
    public function url(Utilisateur $notifiable): string
    {
        return URL::temporarySignedRoute('v1.auth.verify-email', now()->addMinutes(60 * 24), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        assert($notifiable instanceof Utilisateur);

        return Courriel::nouveau($notifiable, 'Confirmez votre adresse e-mail')
            ->line('Merci pour votre inscription sur EPOTracer. Il reste une étape : confirmer que l\'adresse '.$notifiable->email.' est bien la vôtre.')
            ->action('Confirmer mon adresse', $this->url($notifiable))
            ->line('Ce lien est valable 24 heures. Passé ce délai, demandez un nouveau lien depuis la page de connexion.')
            ->line('Si vous n\'avez pas créé de compte, ignorez ce message : aucun compte ne sera activé sans confirmation.');
    }
}
