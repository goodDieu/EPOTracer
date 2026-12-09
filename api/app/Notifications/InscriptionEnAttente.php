<?php

namespace App\Notifications;

use App\Models\Utilisateur;

/** Prévient les administrateurs qu'un compte attend leur activation. */
class InscriptionEnAttente extends NotificationInterne
{
    public function __construct(public readonly Utilisateur $compte) {}

    protected function titre(): string
    {
        return 'Compte en attente d\'activation';
    }

    protected function message(): string
    {
        return $this->compte->libelleAudit().' a confirmé son adresse e-mail mais ne figure pas dans la liste officielle. Vérifiez puis activez le compte.';
    }

    protected function objetCourriel(): string
    {
        return 'Compte à activer : '.$this->compte->nom_complet;
    }

    protected function lien(): string
    {
        return '/utilisateurs?statut=EN_ATTENTE_ACTIVATION';
    }

    protected function icone(): string
    {
        return 'user-check';
    }

    protected function categorie(): string
    {
        return 'action';
    }
}
