<?php

namespace App\Notifications;

use App\Notifications\Concerns\EnvoiEnFile;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail indispensable au compte (invitation, confirmation, sécurité…) :
 * toujours envoyé, quelles que soient les préférences de notification.
 */
abstract class CourrielTransactionnel extends Notification implements ShouldQueueAfterCommit
{
    use EnvoiEnFile;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;
}
