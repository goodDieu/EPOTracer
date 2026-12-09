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

    protected function categorie(): string
    {
        return 'information';
    }
}
