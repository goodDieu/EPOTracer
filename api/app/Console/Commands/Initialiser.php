<?php

namespace App\Console\Commands;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Etablissement;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Support\Courriels\Courriel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Initialisation idempotente d'une installation (lancée à chaque démarrage du conteneur) :
 * réglages de l'établissement, puis premier administrateur s'il n'en existe aucun.
 * N'affiche jamais de mot de passe.
 */
class Initialiser extends Command
{
    protected $signature = 'app:initialiser';

    protected $description = 'Prépare une installation : réglages de l\'établissement et premier administrateur (INITIAL_ADMIN_*)';

    public function handle(JournalAuditService $journal): int
    {
        Etablissement::courant();

        if (Utilisateur::where('type_profil', TypeProfil::Administrateur)->exists()) {
            $this->components->info('Un administrateur existe déjà : rien à créer.');

            return self::SUCCESS;
        }

        /** @var array{email: string|null, mot_de_passe: string|null, nom: string, prenom: string} $admin */
        $admin = config('deploiement.admin_initial');
        if (! $admin['email'] || ! $admin['mot_de_passe']) {
            $this->components->warn('Aucun administrateur. Renseignez INITIAL_ADMIN_EMAIL et INITIAL_ADMIN_PASSWORD puis redémarrez, ou lancez php artisan app:create-admin.');

            return self::SUCCESS;
        }

        $email = mb_strtolower(trim($admin['email']));
        $validation = Validator::make(
            ['email' => $email, 'password' => $admin['mot_de_passe']],
            ['email' => ['required', 'email', 'max:255', 'unique:utilisateurs,email'], 'password' => ['required', Password::defaults()]],
        );
        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $erreur) {
                $this->components->error('Premier administrateur non créé : '.$erreur);
            }

            return self::FAILURE;
        }

        $compte = new Utilisateur;
        $compte->forceFill([
            'nom' => $admin['nom'],
            'prenom' => $admin['prenom'],
            'email' => $email,
            'password' => $admin['mot_de_passe'],
            'type_profil' => TypeProfil::Administrateur,
            'statut' => StatutCompte::Actif,
            'email_verified_at' => now(),
            // Le mot de passe a transité par l'hébergeur : il doit être changé à la première connexion.
            'doit_changer_mot_de_passe' => true,
        ])->save();

        $journal->enregistrer(ActionAudit::CreationCompte, null, $compte, apres: [
            'type_profil' => TypeProfil::Administrateur->value,
            'origine' => 'premier démarrage (app:initialiser)',
        ]);
        $this->components->info('Premier administrateur créé : '.Courriel::masquer($email).'. Il devra changer son mot de passe à la première connexion.');

        return self::SUCCESS;
    }
}
