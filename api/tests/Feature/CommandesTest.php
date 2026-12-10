<?php

namespace Tests\Feature;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Database\Seeders\DemoSeeder;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class CommandesTest extends TestCase
{
    public function test_create_admin_cree_un_administrateur_actif(): void
    {
        $commande = $this->artisan('app:create-admin', ['--nom' => 'Sawadogo', '--prenom' => 'Aminata', '--email' => 'Admin@Exemple.bf']);
        $this->assertInstanceOf(PendingCommand::class, $commande);

        $commande->expectsQuestion('Mot de passe (12 caractères min., lettres, chiffres, symboles)', 'Admin-Secret-2026!')
            ->expectsQuestion('Confirmez le mot de passe', 'Admin-Secret-2026!')
            ->assertSuccessful()
            ->run();

        $admin = Utilisateur::where('email', 'admin@exemple.bf')->firstOrFail();
        $this->assertSame(TypeProfil::Administrateur, $admin->type_profil);
        $this->assertSame(StatutCompte::Actif, $admin->statut);
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertDatabaseHas('journal_audit', ['action' => 'CREATION_COMPTE', 'sujet_id' => $admin->id]);
    }

    public function test_create_admin_refuse_un_mot_de_passe_faible(): void
    {
        $commande = $this->artisan('app:create-admin', ['--nom' => 'A', '--prenom' => 'B', '--email' => 'a@exemple.bf']);
        $this->assertInstanceOf(PendingCommand::class, $commande);

        $commande->expectsQuestion('Mot de passe (12 caractères min., lettres, chiffres, symboles)', 'faible')
            ->expectsQuestion('Confirmez le mot de passe', 'faible')
            ->assertFailed()
            ->run();

        $this->assertDatabaseMissing('utilisateurs', ['email' => 'a@exemple.bf']);
    }

    public function test_le_demo_seeder_cree_un_compte_par_profil(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (TypeProfil::cases() as $profil) {
            $this->assertDatabaseHas('utilisateurs', ['type_profil' => $profil->value, 'statut' => 'ACTIF']);
        }
    }

    public function test_premier_administrateur_cree_une_seule_fois_au_demarrage(): void
    {
        // Sans variables : rien n'est créé, le démarrage continue.
        $this->initialiser(0);
        $this->assertDatabaseMissing('utilisateurs', ['type_profil' => 'ADMINISTRATEUR']);

        config()->set('deploiement.admin_initial', ['email' => 'Admin@Exemple.bf', 'mot_de_passe' => 'faible', 'nom' => 'Ouédraogo', 'prenom' => 'Awa']);
        $this->initialiser(1);
        $this->assertDatabaseMissing('utilisateurs', ['type_profil' => 'ADMINISTRATEUR']);

        config()->set('deploiement.admin_initial.mot_de_passe', 'Initial-Secret-2026!');
        $commande = $this->artisan('app:initialiser');
        $this->assertInstanceOf(PendingCommand::class, $commande);
        $commande->expectsOutputToContain('a***@exemple.bf')->doesntExpectOutputToContain('Initial-Secret-2026!')->assertExitCode(0)->run();

        $admin = Utilisateur::where('email', 'admin@exemple.bf')->firstOrFail();
        $this->assertSame(TypeProfil::Administrateur, $admin->type_profil);
        $this->assertSame(StatutCompte::Actif, $admin->statut);
        $this->assertTrue((bool) $admin->doit_changer_mot_de_passe);

        // Idempotent : un second démarrage ne crée rien.
        $this->initialiser(0);
        $this->assertSame(1, Utilisateur::where('type_profil', TypeProfil::Administrateur)->count());
    }

    private function initialiser(int $code): void
    {
        $commande = $this->artisan('app:initialiser');
        $this->assertInstanceOf(PendingCommand::class, $commande);
        $commande->assertExitCode($code)->run();
    }
}
