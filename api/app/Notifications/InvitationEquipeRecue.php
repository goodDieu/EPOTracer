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

    protected function objetCourriel(): string
    {
        return 'Invitation à rejoindre l\'équipe « '.$this->equipe->nom.' »';
    }

    protected function lignesCourriel(object $notifiable): array
    {
        return [
            $this->chef->nom_complet.', chef de l\'équipe « '.$this->equipe->nom.' », vous invite à la rejoindre pour le projet tutoré de cette année.',
            'Ouvrez « Mes équipes » pour accepter ou refuser l\'invitation. Les règles de votre département s\'appliquent : une seule équipe par année universitaire et une taille d\'équipe limitée.',
        ];
    }

    protected function libelleAction(): string
    {
        return 'Répondre à l\'invitation';
    }

    protected function categorie(): string
    {
        return 'action';
    }
}
