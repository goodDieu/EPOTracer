<?php

namespace App\Support;

/**
 * Mode démonstration : adresses des comptes de démo réécrites en alias « + » d'une seule vraie boîte,
 * pour que tous les e-mails de la démo arrivent au même endroit (Gmail et la plupart des messageries
 * livrent ma.boite+etudiant@gmail.com dans ma.boite@gmail.com).
 */
final class Demo
{
    /** Domaines fictifs du jeu de démonstration. */
    public const DOMAINES = ['epotracer.local', 'epo.bf', 'etu.epo.bf', 'exemple.bf', 'sahel-energie.example'];

    public const MOT_DE_PASSE_DEVELOPPEMENT = 'Demo-EPOTracer-2026!';

    public static function autorisee(): bool
    {
        return (bool) config('deploiement.demo.autorisee');
    }

    /** Alias de démo d'une adresse du jeu (inchangée si aucune boîte n'est configurée ou si l'adresse n'est pas fictive). */
    public static function adresse(string $email): string
    {
        $base = trim((string) config('deploiement.demo.email'));
        if ($base === '' || ! str_contains($base, '@')) {
            return $email;
        }
        [$local, $domaine] = explode('@', mb_strtolower($email), 2);
        if (! in_array($domaine, self::DOMAINES, true)) {
            return $email;
        }
        [$boite, $domaineBase] = explode('@', mb_strtolower($base), 2);
        $etiquette = trim((string) preg_replace('/[^a-z0-9.-]+/', '-', explode('@', $local)[0]), '-.');

        // Comptes principaux : ma.boite+admin, ma.boite+etudiant ; les autres : ma.boite+prenom.nom.
        return $boite.'+'.$etiquette.'@'.$domaineBase;
    }
}
