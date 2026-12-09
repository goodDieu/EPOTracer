<?php

namespace App\Notifications;

use App\Models\Equipe;
use App\Models\Utilisateur;

class ReponseInvitationEquipe extends NotificationInterne
{
    public function __construct(public readonly Equipe $equipe, public readonly Utilisateur $etudiant, public readonly bool $acceptee) {}

    protected function titre(): string
    {
        return $this->acceptee ? 'Invitation acceptée' : 'Invitation refusée';
    }

    protected function message(): string
    {
        return $this->etudiant->nom_complet.($this->acceptee ? ' a rejoint' : ' a refusé de rejoindre').' l\'équipe « '.$this->equipe->nom.' ».';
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
        return $this->etudiant->nom_complet.($this->acceptee ? ' a accepté' : ' a décliné').' votre invitation';
    }

    protected function lignesCourriel(object $notifiable): array
    {
        return $this->acceptee
            ? [$this->etudiant->nom_complet.' a accepté votre invitation et fait désormais partie de l\'équipe « '.$this->equipe->nom.' ».']
            : [$this->etudiant->nom_complet.' a décliné votre invitation à rejoindre l\'équipe « '.$this->equipe->nom.' ».', 'Vous pouvez inviter un autre étudiant depuis « Mes équipes ».'];
    }

    protected function categorie(): string
    {
        return 'information';
    }
}
