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

    protected function objetCourriel(): string
    {
        return 'Vous êtes chef de l\'équipe « '.$this->equipe->nom.' »';
    }

    protected function lignesCourriel(object $notifiable): array
    {
        return [
            'Vous êtes désormais chef de l\'équipe « '.$this->equipe->nom.' ».',
            'Vous pouvez inviter des membres, choisir un sujet et soumettre les listes d\'achat au nom de l\'équipe.',
        ];
    }

    protected function categorie(): string
    {
        return 'information';
    }
}
