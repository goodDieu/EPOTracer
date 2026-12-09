<?php

namespace App\Notifications;

use App\Models\Utilisateur;
use App\Support\Courriels\Courriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;

/**
 * E-mail d'invitation d'un compte créé par l'administration.
 * Il ne contient jamais le mot de passe : celui-ci est communiqué par l'administration.
 */
class InvitationCompte extends CourrielTransactionnel
{
    public function toMail(object $notifiable): MailMessage
    {
        $utilisateur = $notifiable instanceof Utilisateur ? $notifiable : null;
        $expiration = $utilisateur?->mot_de_passe_expire_le !== null
            ? Carbon::parse($utilisateur->mot_de_passe_expire_le)->translatedFormat('j F Y')
            : null;
        $profil = $utilisateur !== null ? ' en tant que '.mb_strtolower($utilisateur->type_profil->libelle()) : '';

        return Courriel::nouveau($notifiable, 'Votre compte a été créé', 'Bienvenue')
            ->line('L\'administration de votre établissement ('.Courriel::marque()['nom'].') vous a créé un compte EPOTracer'.$profil.'.')
            ->line('EPOTracer réunit le suivi des projets tutorés : sujets, équipes, encadrement, achats, laboratoire et soutenances.')
            ->line('Pour vous connecter, utilisez votre adresse e-mail'.($utilisateur ? ' ('.$utilisateur->email.')' : '').' et le mot de passe provisoire que l\'administration vous communique directement. Par sécurité, il n\'est jamais envoyé par e-mail.')
            ->action('Se connecter', Courriel::lien('/connexion'))
            ->line($expiration !== null
                ? 'Le mot de passe provisoire est valable 7 jours, jusqu\'au '.$expiration.'. À la première connexion, vous choisirez votre propre mot de passe.'
                : 'À la première connexion, vous choisirez votre propre mot de passe.');
    }
}
