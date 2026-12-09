<?php

namespace App\Notifications;

use App\Models\Equipe;

class NouveauChefEquipe extends NotificationInterne
{
    public function __construct(public readonly Equipe $equipe) {}

    protected function titre(): string
    {
        return 'Vous êtes chef d\'équipe';
    }

    protected function message(): string
    {
        return 'Vous êtes désormais chef de l\'équipe « '.$this->equipe->nom.' ».';
    }

    protected function lien(): string
    {
        return '/equipes';
    }

    protected function icone(): string
    {
        return 'crown';
    }

    protected function categorie(): string
    {
        return 'information';
    }
}
