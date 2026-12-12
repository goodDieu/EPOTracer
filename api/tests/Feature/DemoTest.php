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

/** Jeu de démonstration local (développement, tests) : jamais sur le site en ligne. */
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

    private function vraieDonnee(string $titre): void
    {
        $chef = Utilisateur::factory()->create();
        $departement = Departement::firstOrCreate(['code' => 'ZZ'], ['nom' => 'Département réel']);
        Sujet::create(['departement_id' => $departement->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $chef->id, 'type_projet' => 'PFA', 'statut' => 'BROUILLON', 'titre' => $titre]);
    }

    public function test_chargement_local_avec_alias_d_une_seule_boite_sans_envoyer_d_e_mail(): void
    {
        config()->set('deploiement.demo.email', ' Ma.Boite@gmail.com ');
        config()->set('securite.demo_password', 'Jury-HackEPO-2026!');
        $this->demo(0, 'Jeu de démonstration chargé');

        $this->assertTrue(Utilisateur::where('email', 'ma.boite+admin@gmail.com')->exists());
        $this->assertSame(0, Utilisateur::where('email', 'like', '%@epotracer.local')->orWhere('email', 'like', '%epo.bf')->count());
        $this->assertSame(0, EtudiantAutorise::where('email', 'like', '%epo.bf')->count());
        $this->assertSame(4, ProjetArchive::where('publie', true)->count());
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages(), 'Aucun e-mail pendant le chargement');

        $this->postJson('/api/v1/auth/login', ['email' => 'ma.boite+enseignant@gmail.com', 'password' => 'Jury-HackEPO-2026!'])->assertOk();
        // Plus aucun compte de démonstration annoncé sur la page de connexion.
        $this->getJson('/api/v1/etablissement')->assertOk()->assertJsonMissingPath('data.comptes_demo');

        $this->demo(0, 'déjà chargé');
    }

    public function test_jamais_par_dessus_de_vraies_donnees_sauf_reinitialisation_locale(): void
    {
        $this->vraieDonnee('Vrai sujet');
        $this->demo(1, 'déjà des données');
        $this->assertTrue(Sujet::where('titre', 'Vrai sujet')->exists());

        $this->demo(0, 'Jeu de démonstration chargé', ['--reinitialiser' => true]);
        $this->assertFalse(Sujet::where('titre', 'Vrai sujet')->exists());
    }

    public function test_jamais_sur_le_site_en_ligne(): void
    {
        $this->vraieDonnee('Sujet en ligne');
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->demo(1, 'jamais sur le site en ligne');
        $this->demo(1, 'jamais sur le site en ligne', ['--reinitialiser' => true]);
        $this->assertTrue(Sujet::where('titre', 'Sujet en ligne')->exists(), 'Rien n\'est effacé');
        $this->assertFalse(Utilisateur::where('email', 'admin@epotracer.local')->exists());
    }
}
