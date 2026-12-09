<?php

namespace App\Notifications;

use App\Models\Equipe;

class EquipeDissoute extends NotificationInterne
{
    public function __construct(public readonly Equipe $equipe) {}

    protected function titre(): string
    {
        return 'Équipe dissoute';
    }

    protected function message(): string
    {
        return 'L\'équipe « '.$this->equipe->nom.' » a été dissoute par son chef.';
    }

    protected function lien(): string
    {
        return '/equipes';
    }

    protected function icone(): string
    {
        return 'users-round';
    }

    protected function objetCourriel(): string
    {
        return 'L\'équipe « '.$this->equipe->nom.' » a été dissoute';
    }

    protected function lignesCourriel(object $notifiable): array
    {
        return [$this->message(), 'Vous pouvez rejoindre une autre équipe ou en créer une nouvelle depuis « Mes équipes ».'];
    }

    protected function categorie(): string
    {
        return 'information';
    }
}
