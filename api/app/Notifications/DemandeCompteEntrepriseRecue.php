<?php

namespace App\Notifications;

use App\Models\DemandeCompteEntreprise;

/** Prévient le chef de département (ou l'administration) d'une demande de compte entreprise. */
class DemandeCompteEntrepriseRecue extends NotificationInterne
{
    public function __construct(public readonly DemandeCompteEntreprise $demande) {}

    protected function titre(): string
    {
        return 'Nouvelle demande de compte entreprise';
    }

    protected function message(): string
    {
        return $this->demande->entreprise->raison_sociale.' ('.$this->demande->representant->nom_complet.') demande un compte partenaire.';
    }

    protected function objetCourriel(): string
    {
        return 'Demande de compte entreprise : '.$this->demande->entreprise->raison_sociale;
    }

    protected function lignesCourriel(object $notifiable): array
    {
        return [
            $this->message(),
            'Vérifiez l\'entreprise et son représentant, puis validez ou refusez la demande. Le représentant sera prévenu par e-mail.',
        ];
    }

    protected function lien(): string
    {
        return '/demandes-entreprises';
    }

    protected function icone(): string
    {
        return 'briefcase';
    }

    protected function categorie(): string
    {
        return 'action';
    }
}
