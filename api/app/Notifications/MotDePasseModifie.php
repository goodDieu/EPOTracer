<?php

namespace App\Notifications;

use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;

/** Alerte de sécurité : le mot de passe du compte vient d'être modifié. */
class MotDePasseModifie extends CourrielTransactionnel
{
    public function __construct(
        public readonly string $quand,
        public readonly ?string $adresseIp = null,
        public readonly ?string $appareil = null,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $date = Carbon::parse($this->quand)->timezone((string) config('app.timezone'));
        $origine = array_filter([$this->appareil, $this->adresseIp ? 'adresse IP '.$this->adresseIp : null]);

        return Courriel::nouveau($notifiable, 'Votre mot de passe a été modifié', 'Sécurité')
            ->line('Le mot de passe de votre compte EPOTracer a été modifié le '.$date->translatedFormat('j F Y \à H\hi').($origine ? ' ('.implode(', ', $origine).')' : '').'.')
            ->line('Si c\'est bien vous, aucune action n\'est nécessaire.')
            ->action('Ce n\'était pas moi', Courriel::lien('/mot-de-passe-oublie'))
            ->line('Sinon, réinitialisez immédiatement votre mot de passe puis fermez les sessions inconnues dans « Sécurité et sessions ».');
    }
}
