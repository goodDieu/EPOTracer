<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notification affichée dans l'application (cloche de la barre supérieure).
 * Contenu : titre, message, lien vers l'écran concerné, icône et catégorie.
 */
abstract class NotificationInterne extends Notification
{
    abstract protected function titre(): string;

    abstract protected function message(): string;

    protected function lien(): ?string
    {
        return null;
    }

    protected function icone(): string
    {
        return 'bell';
    }

    protected function categorie(): string
    {
        return 'information';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->titre(),
            'message' => $this->message(),
            'lien' => $this->lien(),
            'icone' => $this->icone(),
            'categorie' => $this->categorie(),
        ];
    }
}
