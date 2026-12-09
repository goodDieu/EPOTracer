<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use Illuminate\Notifications\Messages\MailMessage;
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
        // Copie par courriel si l'utilisateur l'a demandé dans ses préférences.
        $courriel = $notifiable instanceof Utilisateur && (bool) (($notifiable->preferences ?? [])['notifications_courriel'] ?? false);

        return $courriel ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->titre().' — EPOTracer')->greeting('Bonjour,')->line($this->message());
        if ($this->lien() !== null) {
            $message->action('Ouvrir dans EPOTracer', rtrim((string) config('app.frontend_url'), '/').$this->lien());
        }

        return $message->salutation('EPOTracer · suivi des projets tutorés')
            ->line('Vous recevez ce courriel parce que vous l\'avez demandé dans vos préférences.');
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
