<?php

namespace App\Notifications;

use App\Models\Equipe;

class RetraitEquipe extends NotificationInterne
{
    public function __construct(public readonly Equipe $equipe) {}

    protected function titre(): string
    {
        return 'Vous ne faites plus partie d\'une équipe';
    }

    protected function message(): string
    {
        return 'Vous avez été retiré(e) de l\'équipe « '.$this->equipe->nom.' ». Vous pouvez rejoindre ou créer une autre équipe.';
    }

    protected function lien(): string
    {
        return '/equipes';
    }

    protected function icone(): string
    {
        return 'user-minus';
    }

    protected function objetCourriel(): string
    {
        return 'Vous ne faites plus partie de l\'équipe « '.$this->equipe->nom.' »';
    }

    protected function categorie(): string
    {
        return 'information';
    }
}
