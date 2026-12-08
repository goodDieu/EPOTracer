<?php

namespace App\Console\Commands;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('app:create-admin {--nom=} {--prenom=} {--email=}')]
#[Description('Crée un compte administrateur actif (le mot de passe est saisi de façon masquée).')]
class CreateAdmin extends Command
{
    public function handle(JournalAuditService $journal): int
    {
        $nom = $this->option('nom') ?: text('Nom', required: true);
        $prenom = $this->option('prenom') ?: text('Prénom', required: true);
        $email = mb_strtolower(trim((string) ($this->option('email') ?: text('Adresse e-mail', required: true))));
        $motDePasse = password('Mot de passe (12 caractères min., lettres, chiffres, symboles)', required: true);
        $confirmation = password('Confirmez le mot de passe', required: true);

        $validation = Validator::make(
            ['nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'password' => $motDePasse, 'password_confirmation' => $confirmation],
            [
                'nom' => ['required', 'string', 'max:100'],
                'prenom' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:255', 'unique:utilisateurs,email'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $erreur) {
                $this->components->error($erreur);
            }

            return self::FAILURE;
        }

        $admin = new Utilisateur;
        $admin->forceFill([
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'password' => $motDePasse,
            'type_profil' => TypeProfil::Administrateur,
            'statut' => StatutCompte::Actif,
            'email_verified_at' => now(),
            'doit_changer_mot_de_passe' => false,
        ])->save();

        $journal->enregistrer(ActionAudit::CreationCompte, null, $admin, apres: [
            'type_profil' => TypeProfil::Administrateur->value,
            'origine' => 'commande app:create-admin',
        ]);

        $this->components->info("Administrateur {$admin->nom_complet} créé.");

        return self::SUCCESS;
    }
}
