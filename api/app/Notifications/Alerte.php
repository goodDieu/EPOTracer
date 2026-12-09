<?php

namespace App\Notifications;

/** Notification interne générique (titre, message, lien, icône). */
class Alerte extends NotificationInterne
{
    public function __construct(
        private readonly string $titreAlerte,
        private readonly string $messageAlerte,
        private readonly ?string $lienAlerte = null,
        private readonly string $iconeAlerte = 'bell',
        private readonly string $categorieAlerte = 'information',
    ) {}

    protected function titre(): string
    {
        return $this->titreAlerte;
    }

    protected function message(): string
    {
        return $this->messageAlerte;
    }

    protected function lien(): ?string
    {
        return $this->lienAlerte;
    }

    protected function icone(): string
    {
        return $this->iconeAlerte;
    }

    protected function categorie(): string
    {
        return $this->categorieAlerte;
    }
}
