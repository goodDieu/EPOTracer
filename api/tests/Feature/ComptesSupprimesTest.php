<?php

namespace Tests\Feature;

use App\Enums\RoleEquipe;
use App\Enums\StatutMembre;
use App\Models\ChefDepartement;
use App\Models\Encadrement;
use App\Models\Equipe;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Notifications\NouveauChefEquipe;
use Database\Seeders\DemoSeeder;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as Routes;
use Tests\TestCase;

/**
 * Supprimer un compte, quel que soit son profil, ne casse aucune page : les historiques gardent le nom de la
 * personne, les fonctions en cours sont closes ou transmises.
 */
class ComptesSupprimesTest extends TestCase
{
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('securite.demo_password', self::MOT_DE_PASSE);
        app(DemoSeeder::class)->run();
        $this->admin = Utilisateur::where('email', 'admin@epotracer.local')->firstOrFail();
        $this->connecter($this->admin);
    }

    private function supprimer(Utilisateur $compte): void
    {
        $this->deleteJson("/api/v1/admin/comptes/{$compte->id}")->assertSuccessful();
    }

    /** @return list<string> pages en erreur 500 */
    private function parcourir(): array
    {
        $chemins = [];
        foreach (Routes::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'api/v1/') && ! str_contains($route->uri(), '{')) {
                $chemins[] = '/'.$route->uri();
            }
        }
        foreach (Sujet::pluck('id') as $id) {
            $chemins[] = "/api/v1/sujets/{$id}";
        }
        foreach (Projet::pluck('id') as $id) {
            $chemins[] = "/api/v1/projets/{$id}";
        }
        foreach (Equipe::pluck('id') as $id) {
            $chemins[] = "/api/v1/equipes/{$id}";
        }
        $erreurs = [];
        foreach ($chemins as $chemin) {
            $statut = $this->getJson($chemin)->baseResponse->getStatusCode();
            if ($statut >= 500) {
                $erreurs[] = "{$chemin} : {$statut}";
            }
        }

        return $erreurs;
    }

    public function test_un_compte_de_chaque_profil_supprime_aucune_page_ne_plante(): void
    {
        foreach (['etudiant@epotracer.local', 'enseignant@epotracer.local', 'csaf@epotracer.local', 'labo@epotracer.local', 'entreprise@epotracer.local'] as $email) {
            $this->supprimer(Utilisateur::where('email', $email)->firstOrFail());
        }
        $this->assertSame([], $this->parcourir());

        // Vu par un étudiant resté dans l'équipe du chef supprimé.
        $restant = MembreEquipe::with('etudiant')->where('statut', StatutMembre::Acceptee)->where('role', RoleEquipe::Chef)->firstOrFail()->etudiant;
        $this->connecter($restant);
        $this->getJson('/api/v1/equipes')->assertOk();
    }

    public function test_chef_d_equipe_supprime_le_role_passe_au_membre_le_plus_ancien(): void
    {
        Notification::fake();
        $chef = Utilisateur::where('email', 'etudiant@epotracer.local')->firstOrFail();
        $adhesion = MembreEquipe::where('etudiant_id', $chef->id)->where('role', RoleEquipe::Chef)->firstOrFail();
        $successeur = MembreEquipe::where('equipe_id', $adhesion->equipe_id)->where('statut', StatutMembre::Acceptee)->whereKeyNot($adhesion->id)->orderBy('created_at')->firstOrFail();

        $this->supprimer($chef);

        $this->assertSame(StatutMembre::Retiree, $adhesion->fresh()?->statut);
        $this->assertSame(RoleEquipe::Chef, $successeur->fresh()?->role);
        Notification::assertSentTo($successeur->etudiant, NouveauChefEquipe::class);
    }

    public function test_chef_de_departement_et_encadrant_supprimes(): void
    {
        Notification::fake();
        // Encadrant (autre que le chef) : le chef du département est prévenu pour désigner un remplaçant.
        $encadrement = Encadrement::with('sujet.departement.chefActuel.enseignant', 'enseignant')->get()
            ->first(fn (Encadrement $e): bool => $e->sujet->departement->chefActuel !== null && $e->sujet->departement->chefActuel->enseignant_id !== $e->enseignant_id);
        $this->assertNotNull($encadrement, 'Le jeu de démo contient un encadrant qui n\'est pas chef');
        $chefDuDepartement = $encadrement->sujet->departement->chefActuel?->enseignant;
        $this->assertNotNull($chefDuDepartement);
        $this->supprimer($encadrement->enseignant);
        Notification::assertSentTo($chefDuDepartement, Alerte::class);
        // L'encadrement reste dans l'historique, avec le nom.
        $this->assertNotNull($encadrement->fresh()?->enseignant?->nom_complet);

        // Chef de département : fonction close, le département attend un nouveau chef.
        $this->supprimer($chefDuDepartement);
        $this->assertNotNull(ChefDepartement::where('enseignant_id', $chefDuDepartement->id)->value('date_fin'));
        $this->assertSame([], $this->parcourir());
    }
}
