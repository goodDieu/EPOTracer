<?php

namespace App\Notifications;

use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;

/** Adresse confirmée, mais le compte attend encore une activation (administration ou département). */
class InscriptionEnregistree extends CourrielTransactionnel
{
    public function toMail(object $notifiable): MailMessage
    {
        $entreprise = $notifiable instanceof Utilisateur && $notifiable->type_profil === TypeProfil::Entreprise;

        $message = Courriel::nouveau($notifiable, 'Inscription enregistrée, activation en cours')
            ->line('Merci, votre adresse e-mail est confirmée.');

        if ($entreprise) {
            $message->line('Votre demande de compte partenaire est transmise au département concerné. Il vérifie les informations de l\'entreprise avant de valider le compte.');
        } else {
            $message->line('Votre nom ne figure pas encore dans la liste officielle des étudiants inscrits : l\'administration vérifie votre inscription avant d\'activer votre compte.');
        }

        return $message
            ->line('Vous recevrez un e-mail dès que votre compte sera actif. Inutile de vous réinscrire en attendant.');
    }
}
