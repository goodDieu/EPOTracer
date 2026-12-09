<?php

namespace App\Notifications;

use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail de test, envoyé immédiatement (sans file d'attente) pour vérifier
 * la configuration SMTP : la réussite ou l'erreur est connue tout de suite.
 */
class CourrielTest extends Notification
{
    public function __construct(public readonly ?string $demandeur = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hote = (string) config('mail.mailers.'.config('mail.default').'.host');

        return Courriel::nouveau($notifiable, 'E-mail de test', 'Test')
            ->line('Cet e-mail confirme que l\'envoi depuis EPOTracer fonctionne.')
            ->line('Envoyé le '.now()->translatedFormat('j F Y \à H\hi').' par le service « '.config('mail.default').' »'.($hote !== '' ? ' ('.$hote.')' : '').($this->demandeur ? ', à la demande de '.$this->demandeur : '').'.')
            ->action('Ouvrir EPOTracer', Courriel::lien('/'))
            ->line('Vous pouvez supprimer ce message.');
    }
}
