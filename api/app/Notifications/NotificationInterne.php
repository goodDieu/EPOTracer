<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use App\Notifications\Concerns\EnvoiEnFile;
use App\Support\Courriels\Courriel;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notification affichée dans l'application (cloche de la barre supérieure).
 * Contenu : titre, message, lien vers l'écran concerné, icône et catégorie.
 * Une copie par e-mail part (en file d'attente) si l'utilisateur l'a demandé dans ses préférences.
 */
abstract class NotificationInterne extends Notification implements ShouldQueueAfterCommit
{
    use EnvoiEnFile;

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

    /** Objet de l'e-mail (sans le préfixe « [EPOTracer] », ajouté automatiquement). */
    protected function objetCourriel(): string
    {
        return $this->titre();
    }

    /**
     * Paragraphes placés avant le bouton.
     *
     * @return list<string>
     */
    protected function lignesCourriel(object $notifiable): array
    {
        return [$this->message()];
    }

    /**
     * Paragraphes placés après le bouton.
     *
     * @return list<string>
     */
    protected function complementsCourriel(object $notifiable): array
    {
        return [];
    }

    protected function libelleAction(): string
    {
        return Courriel::libelleAction($this->lien(), $this->categorie());
    }

    protected function copieDesNotifications(): bool
    {
        return true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = Courriel::nouveau($notifiable, $this->objetCourriel(), $this->categorie() === 'action' ? 'Action attendue' : null);

        foreach ($this->lignesCourriel($notifiable) as $ligne) {
            $message->line($ligne);
        }
        if ($this->lien() !== null) {
            $message->action($this->libelleAction(), Courriel::lien($this->lien()));
        }
        foreach ($this->complementsCourriel($notifiable) as $ligne) {
            $message->line($ligne);
        }
        if ($this->copieDesNotifications()) {
            $message->line('Vous recevez cette copie de votre notification EPOTracer parce que vous l\'avez demandée dans vos préférences.');
        }

        return $message;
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
