<?php

namespace App\Notifications;

use App\Models\Sujet;

/** Notification interne liée à un sujet (soumission, évaluation, décision, choix…). */
class SujetNotification extends NotificationInterne
{
    public function __construct(
        public readonly Sujet $sujet,
        private readonly string $titreNotification,
        private readonly string $messageNotification,
        private readonly string $lienNotification = '/sujets',
        private readonly string $categorieNotification = 'information',
    ) {}

    protected function titre(): string
    {
        return $this->titreNotification;
    }

    protected function message(): string
    {
        return $this->messageNotification;
    }

    protected function lien(): string
    {
        return $this->lienNotification;
    }

    protected function objetCourriel(): string
    {
        return $this->titreNotification.' : « '.mb_strimwidth($this->sujet->titre, 0, 70, '…').' »';
    }

    protected function icone(): string
    {
        return 'book-open-text';
    }

    protected function categorie(): string
    {
        return $this->categorieNotification;
    }
}
