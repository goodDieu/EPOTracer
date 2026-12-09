<?php

namespace App\Services;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

/** Envoie une notification à tous les administrateurs actifs. */
class NotifieurAdministration
{
    public function notifier(Notification $notification): void
    {
        $administrateurs = Utilisateur::where('type_profil', TypeProfil::Administrateur)
            ->where('statut', StatutCompte::Actif)
            ->get();

        Notifications::send($administrateurs, $notification);
    }
}
