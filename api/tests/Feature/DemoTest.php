<?php

namespace Tests\Feature;

use App\Models\Departement;
use App\Models\EtudiantAutorise;
use App\Models\ProjetArchive;
use App\Models\Sujet;
use App\Models\Utilisateur;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class DemoTest extends TestCase
{
    /** @param  array<string, mixed>  $options */
    private function demo(int $code, string $texte = '', array $options = []): void
    {
        $commande = $this->artisan('app:demo', $options);
        $this->assertInstanceOf(PendingCommand::class, $commande);
        if ($texte !== '') {
            $commande->expectsOutputToContain($texte);
        }
        $commande->assertExitCode($code)->run();
    }

    private function configurer(): void
    {
        config()->set('deploiement.demo', ['autorisee' => true, 'email' => 'ma.boite@gmail.com', 'mot_de_passe' => 'Jury-HackEPO-2026!']);
        config()->set('securite.demo_password', 'Jury-HackEPO-2026!');
    }

    public function test_desactive_par_defaut(): void
    {
        $this->demo(1, 'DEMO_AUTORISEE=true');
        $this->assertSame(0, Utilisateur::count());
    }

    public function test_chargement_avec_alias_d_une_seule_boite_sans_envoyer_d_e_mail(): void
    {
        $this->configurer();
        $this->demo(0, 'Jeu de démonstration chargé');

        // Tous les comptes de démo pointent vers des alias de la vraie boîte.
        $this->assertTrue(Utilisateur::where('email', 'ma.boite+admin@gmail.com')->exists());
        $this->assertTrue(Utilisateur::where('email', 'ma.boite+etudiant@gmail.com')->exists());
        $this->assertSame(0, Utilisateur::where('email', 'like', '%@epotracer.local')->orWhere('email', 'like', '%epo.bf')->count());
        $this->assertSame(0, EtudiantAutorise::where('email', 'like', '%epo.bf')->count(), 'La liste officielle suit, pour une inscription en direct');
        $this->assertSame(4, ProjetArchive::where('publie', true)->count());
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages(), 'Aucun e-mail pendant le chargement');

        // Connexion avec l'alias et le mot de passe choisi ; comptes listés sur la page de connexion.
        $this->postJson('/api/v1/auth/login', ['email' => 'ma.boite+enseignant@gmail.com', 'password' => 'Jury-HackEPO-2026!'])->assertOk();
        $this->getJson('/api/v1/etablissement')->assertOk()->assertJsonCount(6, 'data.comptes_demo')->assertJsonPath('data.comptes_demo.0.email', 'ma.boite+admin@gmail.com')
            ->assertJsonMissing(['password' => 'Jury-HackEPO-2026!']);

        // Un second lancement ne recharge rien.
        $this->demo(0, 'déjà chargé');
    }

    public function test_jamais_par_dessus_de_vraies_donnees_ni_avec_le_mot_de_passe_connu_en_production(): void
    {
        $this->configurer();
        $chef = Utilisateur::factory()->create();
        $departement = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        Sujet::create(['departement_id' => $departement->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $chef->id, 'type_projet' => 'PFA', 'statut' => 'BROUILLON', 'titre' => 'Vrai sujet']);
        $this->demo(1, 'données réelles');
        $this->assertTrue(Sujet::where('titre', 'Vrai sujet')->exists());

        // En production, le mot de passe connu du développement est refusé.
        Sujet::query()->delete();
        $this->app->detectEnvironment(fn (): string => 'production');
        config()->set('deploiement.demo.mot_de_passe', 'Demo-EPOTracer-2026!');
        $this->demo(1, 'DEMO_PASSWORD');
        // Démo non chargée : aucun compte proposé sur la page de connexion (il serait introuvable).
        $this->getJson('/api/v1/etablissement')->assertOk()->assertJsonCount(0, 'data.comptes_demo');
    }

    private function vraieDonnee(string $titre): void
    {
        $chef = Utilisateur::factory()->create();
        $departement = Departement::firstOrCreate(['code' => 'ZZ'], ['nom' => 'Département réel']);
        Sujet::create(['departement_id' => $departement->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $chef->id, 'type_projet' => 'PFA', 'statut' => 'BROUILLON', 'titre' => $titre]);
    }

    public function test_reinitialisation_a_distance_refusee_avant_tout_effacement_sans_administrateur_initial(): void
    {
        $this->configurer();
        config()->set('deploiement.admin_initial', ['email' => null, 'mot_de_passe' => null, 'nom' => 'A', 'prenom' => 'B']);
        $this->vraieDonnee('Sujet à garder');

        $this->demo(1, 'INITIAL_ADMIN_EMAIL', ['--jeton' => 'jury-1']);
        $this->assertTrue(Sujet::where('titre', 'Sujet à garder')->exists(), 'Rien n\'est effacé');

        config()->set('deploiement.admin_initial', ['email' => 'chef.scolarite@gmail.com', 'mot_de_passe' => 'Admin-Initial-2026!', 'nom' => 'A', 'prenom' => 'B']);
        config()->set('deploiement.demo.mot_de_passe', 'Demo-EPOTracer-2026!');
        $this->demo(1, 'DEMO_PASSWORD', ['--jeton' => 'jury-1']);
        $this->assertTrue(Sujet::where('titre', 'Sujet à garder')->exists());
    }

    public function test_boite_de_demo_avec_majuscules_et_espaces(): void
    {
        config()->set('deploiement.demo', ['autorisee' => true, 'email' => ' Ma.Boite@gmail.com ', 'mot_de_passe' => 'Jury-HackEPO-2026!']);
        config()->set('securite.demo_password', 'Jury-HackEPO-2026!');
        $this->demo(0, 'Jeu de démonstration chargé');
        $this->postJson('/api/v1/auth/login', ['email' => 'ma.boite+csaf@gmail.com', 'password' => 'Jury-HackEPO-2026!'])->assertOk();
    }

    public function test_reinitialisation_a_distance_une_seule_fois_par_valeur(): void
    {
        $this->configurer();
        config()->set('deploiement.admin_initial', ['email' => 'chef.scolarite@gmail.com', 'mot_de_passe' => 'Admin-Initial-2026!', 'nom' => 'Ouédraogo', 'prenom' => 'Awa']);
        $this->vraieDonnee('Essai à effacer');

        // Première fois : base effacée, démo et administrateur initial rechargés, aucun e-mail.
        $this->demo(0, 'base effacée puis démo chargée', ['--jeton' => 'jury-1']);
        $this->assertFalse(Sujet::where('titre', 'Essai à effacer')->exists());
        $this->assertTrue(Utilisateur::where('email', 'ma.boite+admin@gmail.com')->exists());
        $this->assertTrue(Utilisateur::where('email', 'chef.scolarite@gmail.com')->exists());
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());

        // Redémarrages suivants avec la même valeur : rien n'est effacé.
        $this->vraieDonnee('Créé pendant la démo');
        $this->demo(0, 'déjà effectuée', ['--jeton' => 'jury-1']);
        $this->assertTrue(Sujet::where('titre', 'Créé pendant la démo')->exists());

        // Nouvelle valeur : nouvelle réinitialisation.
        $this->demo(0, 'base effacée puis démo chargée', ['--jeton' => 'jury-2']);
        $this->assertFalse(Sujet::where('titre', 'Créé pendant la démo')->exists());
    }
}
