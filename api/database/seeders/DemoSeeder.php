<?php

namespace Database\Seeders;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Comptes de démonstration (un par profil) — DÉVELOPPEMENT UNIQUEMENT.
 * Mot de passe : variable DEMO_PASSWORD du fichier .env (voir README).
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string, 2: TypeProfil}> */
    public const COMPTES = [
        'admin@epotracer.local' => ['Sawadogo', 'Aminata', TypeProfil::Administrateur],
        'etudiant@epotracer.local' => ['Ouedraogo', 'Amadou', TypeProfil::Etudiant],
        'enseignant@epotracer.local' => ['Kabore', 'Issouf', TypeProfil::Enseignant],
        'csaf@epotracer.local' => ['Compaore', 'Mariam', TypeProfil::Csaf],
        'labo@epotracer.local' => ['Zongo', 'Paul', TypeProfil::ResponsableLaboratoire],
        'entreprise@epotracer.local' => ['Traore', 'Salif', TypeProfil::Entreprise],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Le DemoSeeder est réservé au développement.');
        }

        $motDePasse = (string) config('securite.demo_password');

        foreach (self::COMPTES as $email => [$nom, $prenom, $profil]) {
            $utilisateur = Utilisateur::firstOrNew(['email' => $email]);
            $utilisateur->forceFill([
                'nom' => $nom,
                'prenom' => $prenom,
                'password' => $motDePasse,
                'type_profil' => $profil,
                'statut' => StatutCompte::Actif,
                'email_verified_at' => now(),
                'doit_changer_mot_de_passe' => false,
            ])->save();
        }
    }
}
