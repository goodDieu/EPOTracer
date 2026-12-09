<?php

namespace App\Notifications;

use App\Models\Equipe;
use App\Models\Utilisateur;

/** Invitation reçue : l'étudiant peut accepter ou refuser. */
class InvitationEquipeRecue extends NotificationInterne
{
    public function __construct(public readonly Equipe $equipe, public readonly Utilisateur $chef) {}

    protected function titre(): string
    {
        return 'Invitation dans une équipe';
    }

    protected function message(): string
    {
        return $this->chef->nom_complet.' vous invite à rejoindre l\'équipe « '.$this->equipe->nom.' ».';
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
        return 'action';
    }
}
