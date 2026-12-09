<?php

namespace Tests\Feature\Auth;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\DemandeCompteEntreprise;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\EtudiantAutorise;
use App\Models\Utilisateur;
use App\Notifications\CompteActive;
use App\Notifications\DecisionCompteEntreprise;
use App\Notifications\DemandeCompteEntrepriseRecue;
use App\Notifications\InscriptionEnAttente;
use App\Notifications\VerificationAdresseEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class InscriptionTest extends TestCase
{
    /**
     * @param  array<string, string>  $surcharges
     * @return array<string, string>
     */
    private function donnees(array $surcharges = []): array
    {
        return [
            'ine' => 'n01234520231',
            'email' => 'Amadou.Ouedraogo@exemple.bf',
            'nom' => 'Ouedraogo',
            'prenom' => 'Amadou',
            'password' => 'Etudiant-EPO-2026!',
            'password_confirmation' => 'Etudiant-EPO-2026!',
            ...$surcharges,
        ];
    }

    private function lien(Utilisateur $utilisateur): string
    {
        return URL::temporarySignedRoute('v1.auth.verify-email', now()->addDay(), ['id' => $utilisateur->id, 'hash' => sha1($utilisateur->email)]);
    }

    public function test_l_inscription_cree_un_compte_a_confirmer(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', $this->donnees())->assertCreated()->assertJsonStructure(['message']);

        $compte = Utilisateur::where('email', 'amadou.ouedraogo@exemple.bf')->firstOrFail();
        $this->assertSame(StatutCompte::EnAttenteConfirmation, $compte->statut);
        $this->assertSame(TypeProfil::Etudiant, $compte->type_profil);
        $this->assertSame('N01234520231', $compte->etudiant?->ine);
        Notification::assertSentTo($compte, VerificationAdresseEmail::class);

        $this->postJson('/api/v1/auth/login', ['email' => $compte->email, 'password' => 'Etudiant-EPO-2026!'])
            ->assertForbidden()->assertJsonPath('code', 'COMPTE_NON_CONFIRME');
    }

    public function test_les_doublons_et_mots_de_passe_faibles_sont_refuses(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', $this->donnees())->assertCreated();

        $this->postJson('/api/v1/auth/register', $this->donnees(['email' => 'autre@exemple.bf']))
            ->assertStatus(422)->assertJsonValidationErrors('ine');
        $this->postJson('/api/v1/auth/register', $this->donnees(['ine' => 'N0000000001']))
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/register', $this->donnees(['ine' => 'X', 'email' => 'x@exemple.bf', 'password' => 'faible', 'password_confirmation' => 'faible']))
            ->assertStatus(422)->assertJsonValidationErrors(['ine', 'password']);
    }

    public function test_un_etudiant_de_la_liste_officielle_est_active_automatiquement(): void
    {
        Notification::fake();
        $departement = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);
        $classe = Classe::create(['departement_id' => $departement->id, 'nom' => 'L3 GL']);
        $ligne = EtudiantAutorise::create(['ine' => 'N01234520231', 'email' => 'amadou.ouedraogo@exemple.bf', 'departement_id' => $departement->id, 'classe_id' => $classe->id]);

        $this->postJson('/api/v1/auth/register', $this->donnees())->assertCreated();
        $compte = Utilisateur::where('email', 'amadou.ouedraogo@exemple.bf')->firstOrFail();

        $this->withHeaders(['Accept' => 'text/html'])->get($this->lien($compte))
            ->assertRedirect('http://localhost:5173/email-confirme?etat=actif');

        $compte->refresh();
        $this->assertSame(StatutCompte::Actif, $compte->statut);
        $this->assertSame($classe->id, $compte->etudiant?->classe_id);
        $this->assertSame($compte->id, $ligne->fresh()?->utilisateur_id);
        Notification::assertSentTo($compte, CompteActive::class);
        $this->assertDatabaseHas('journal_audit', ['action' => 'ACTIVATION_AUTOMATIQUE', 'sujet_id' => $compte->id]);

        $this->postJson('/api/v1/auth/login', ['email' => $compte->email, 'password' => 'Etudiant-EPO-2026!'])->assertOk();
    }

    public function test_sans_liste_officielle_le_compte_attend_et_l_admin_est_prevenu(): void
    {
        Notification::fake();
        $admin = Utilisateur::factory()->profil(TypeProfil::Administrateur)->create();

        $this->postJson('/api/v1/auth/register', $this->donnees())->assertCreated();
        $compte = Utilisateur::where('email', 'amadou.ouedraogo@exemple.bf')->firstOrFail();

        $this->getJson($this->lien($compte))->assertOk()->assertJsonPath('etat', 'attente');

        $this->assertSame(StatutCompte::EnAttenteActivation, $compte->fresh()?->statut);
        Notification::assertSentTo($admin, InscriptionEnAttente::class);
        Notification::assertNotSentTo($compte, CompteActive::class);
    }

    public function test_un_couple_ine_email_different_ne_suffit_pas(): void
    {
        Notification::fake();
        $departement = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);
        EtudiantAutorise::create(['ine' => 'N01234520231', 'email' => 'vrai@exemple.bf', 'departement_id' => $departement->id]);

        $this->postJson('/api/v1/auth/register', $this->donnees())->assertCreated();
        $compte = Utilisateur::where('email', 'amadou.ouedraogo@exemple.bf')->firstOrFail();
        $this->getJson($this->lien($compte))->assertOk()->assertJsonPath('etat', 'attente');
    }

    public function test_les_notifications_internes_de_l_admin(): void
    {
        $admin = Utilisateur::factory()->profil(TypeProfil::Administrateur)->create();
        $this->postJson('/api/v1/auth/register', $this->donnees())->assertCreated();
        $compte = Utilisateur::where('email', 'amadou.ouedraogo@exemple.bf')->firstOrFail();
        $this->getJson($this->lien($compte))->assertOk();

        $this->connecter($admin);
        $this->getJson('/api/v1/notifications/compteur')->assertOk()->assertJsonPath('data.non_lues', 1);
        $notification = $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.titre', 'Compte en attente d\'activation')
            ->assertJsonPath('data.0.lien', '/utilisateurs?statut=EN_ATTENTE_ACTIVATION')
            ->assertJsonPath('data.0.lue', false)
            ->json('data.0.id');

        $this->patchJson("/api/v1/notifications/{$notification}/lue")->assertOk()->assertJsonPath('data.lue', true);
        $this->getJson('/api/v1/notifications?non_lues=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson('/api/v1/notifications/tout-lire')->assertOk();
    }

    public function test_on_ne_lit_pas_les_notifications_des_autres(): void
    {
        $autre = Utilisateur::factory()->create();
        $autre->notify(new CompteActive);
        $id = $autre->notifications()->firstOrFail()->id;

        $this->connecter(Utilisateur::factory()->create());
        $this->patchJson("/api/v1/notifications/{$id}/lue")->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_demande_de_compte_entreprise_traitee_par_le_chef_du_departement(): void
    {
        Notification::fake();
        $gl = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);
        $el = Departement::create(['nom' => 'Électronique', 'code' => 'EL']);
        $chef = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();
        Enseignant::create(['utilisateur_id' => $chef->id, 'departement_id' => $gl->id]);
        ChefDepartement::create(['departement_id' => $gl->id, 'enseignant_id' => $chef->id, 'date_debut' => now()]);
        $autreChef = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();
        Enseignant::create(['utilisateur_id' => $autreChef->id, 'departement_id' => $el->id]);
        ChefDepartement::create(['departement_id' => $el->id, 'enseignant_id' => $autreChef->id, 'date_debut' => now()]);

        $this->getJson('/api/v1/references/departements')->assertOk()->assertJsonCount(2, 'data');

        $this->postJson('/api/v1/auth/register-company', [
            'nom' => 'Traoré', 'prenom' => 'Salif', 'email' => 'salif@faso-tech.bf', 'poste' => 'Directeur technique',
            'password' => 'Entreprise-2026!', 'password_confirmation' => 'Entreprise-2026!',
            'departement_id' => $gl->id, 'raison_sociale' => 'Faso Tech SARL', 'site_web' => 'https://faso-tech.bf',
        ])->assertCreated();

        $representant = Utilisateur::where('email', 'salif@faso-tech.bf')->firstOrFail();
        $this->getJson($this->lien($representant))->assertOk()->assertJsonPath('etat', 'attente');
        Notification::assertSentTo($chef, DemandeCompteEntrepriseRecue::class);
        Notification::assertNotSentTo($autreChef, DemandeCompteEntrepriseRecue::class);

        // Le chef d'un autre département ne voit ni ne décide la demande.
        $this->connecter($autreChef);
        $this->getJson('/api/v1/demandes-entreprises')->assertOk()->assertJsonPath('meta.total', 0);
        $demandeId = DemandeCompteEntreprise::firstOrFail()->id;
        $this->postJson("/api/v1/demandes-entreprises/{$demandeId}/valider")->assertForbidden();
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->connecter($chef);
        $this->getJson('/api/v1/demandes-entreprises')->assertOk()
            ->assertJsonPath('data.0.entreprise.raison_sociale', 'Faso Tech SARL')
            ->assertJsonPath('data.0.representant.nom_complet', 'Salif Traoré');
        $this->postJson("/api/v1/demandes-entreprises/{$demandeId}/refuser", ['motif' => ''])->assertStatus(422);
        $this->postJson("/api/v1/demandes-entreprises/{$demandeId}/valider")->assertOk()->assertJsonPath('data.statut.code', 'VALIDEE');
        $this->postJson("/api/v1/demandes-entreprises/{$demandeId}/valider")->assertForbidden();

        $this->assertSame(StatutCompte::Actif, $representant->fresh()?->statut);
        Notification::assertSentTo($representant, DecisionCompteEntreprise::class);
    }

    public function test_un_enseignant_non_chef_n_a_pas_acces_aux_demandes(): void
    {
        $this->connecter(Utilisateur::factory()->profil(TypeProfil::Enseignant)->create());
        $this->getJson('/api/v1/demandes-entreprises')->assertForbidden();
    }
}
