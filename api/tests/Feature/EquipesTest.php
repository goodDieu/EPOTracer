<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutMembre;
use App\Enums\TypeProfil;
use App\Http\Resources\Admin\JournalAuditResource;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\JournalAudit;
use App\Models\MembreEquipe;
use App\Models\RegleDepartement;
use App\Models\Utilisateur;
use App\Notifications\InvitationEquipeRecue;
use App\Notifications\NouveauChefEquipe;
use App\Notifications\ReponseInvitationEquipe;
use App\Notifications\RetraitEquipe;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EquipesTest extends TestCase
{
    private Departement $departement;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $this->departement = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $this->classe = Classe::create(['departement_id' => $this->departement->id, 'nom' => 'CI1 GI']);
    }

    private function etudiant(string $prenom, string $nom = 'Ouedraogo', ?Classe $classe = null): Utilisateur
    {
        $compte = Utilisateur::factory()->create(['prenom' => $prenom, 'nom' => $nom]);
        $classe ??= $this->classe;
        Etudiant::create(['utilisateur_id' => $compte->id, 'ine' => 'N'.fake()->unique()->numerify('###########'), 'departement_id' => $classe->departement_id, 'classe_id' => $classe->id]);

        return $compte;
    }

    private function creerEquipe(Utilisateur $chef, string $nom = 'Les Bâtisseurs'): string
    {
        $this->connecter($chef);

        return (string) $this->postJson('/api/v1/equipes', ['nom' => $nom, 'type_projet' => 'PFA'])->assertCreated()->json('data.id');
    }

    private function changerDeSession(Utilisateur $utilisateur): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($utilisateur);
    }

    public function test_creer_une_equipe_fait_de_l_etudiant_le_chef(): void
    {
        $amadou = $this->etudiant('Amadou');
        $this->connecter($amadou);

        $this->postJson('/api/v1/equipes', ['nom' => 'Les Bâtisseurs', 'type_projet' => 'PFA'])
            ->assertCreated()
            ->assertJsonPath('data.nom', 'Les Bâtisseurs')
            ->assertJsonPath('data.chef.nom_complet', 'Amadou Ouedraogo')
            ->assertJsonPath('data.membres.0.role.code', 'CHEF')
            ->assertJsonPath('data.classe.nom', 'CI1 GI')
            ->assertJsonPath('data.taille_max', RegleDepartement::TAILLE_PAR_DEFAUT)
            ->assertJsonPath('data.je_suis_chef', true)
            ->assertJsonPath('data.encadrants', []);

        $this->assertDatabaseHas('journal_audit', ['action' => 'CREATION_EQUIPE', 'sujet_libelle' => 'Équipe · Les Bâtisseurs']);
        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonCount(1, 'data');

        // Une seule équipe par étudiant et par année.
        $this->postJson('/api/v1/equipes', ['nom' => 'Autre', 'type_projet' => 'PFA'])->assertStatus(409)->assertJsonPath('code', 'CONFLIT');
    }

    public function test_les_conditions_de_creation(): void
    {
        $sansClasse = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $sansClasse->id, 'ine' => 'N00000000001']);
        $this->connecter($sansClasse);
        $this->postJson('/api/v1/equipes', ['nom' => 'Solo', 'type_projet' => 'PFA'])->assertStatus(409);
        $this->postJson('/api/v1/equipes', ['nom' => '', 'type_projet' => 'AUTRE'])->assertStatus(422)->assertJsonValidationErrors(['nom', 'type_projet']);

        $this->changerDeSession(Utilisateur::factory()->profil(TypeProfil::Enseignant)->create());
        $this->postJson('/api/v1/equipes', ['nom' => 'Profs', 'type_projet' => 'PFA'])->assertForbidden();
    }

    public function test_sans_annee_ouverte_aucune_equipe(): void
    {
        AnneeAcademique::query()->update(['statut' => StatutAnnee::Cloturee]);
        $this->connecter($this->etudiant('Amadou'));
        $this->postJson('/api/v1/equipes', ['nom' => 'Les Bâtisseurs', 'type_projet' => 'PFA'])
            ->assertStatus(409)->assertJsonPath('message', 'Aucune année universitaire n\'est ouverte : les équipes ne peuvent pas encore être formées.');
    }

    public function test_le_nom_est_unique_dans_le_departement(): void
    {
        $this->creerEquipe($this->etudiant('Amadou'), 'Les Bâtisseurs');
        $this->changerDeSession($this->etudiant('Fatimata', 'Kaboré'));
        $this->postJson('/api/v1/equipes', ['nom' => 'les bâtisseurs', 'type_projet' => 'PFA'])->assertStatus(422)->assertJsonValidationErrors('nom');
    }

    public function test_invitation_acceptee_avec_notifications(): void
    {
        Notification::fake();
        $amadou = $this->etudiant('Amadou');
        $fatimata = $this->etudiant('Fatimata', 'Kaboré');
        $equipe = $this->creerEquipe($amadou);

        $this->getJson("/api/v1/equipes/{$equipe}/invitables")->assertOk()->assertJsonPath('data.0.libelle', 'Fatimata Kaboré')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $fatimata->id])
            ->assertOk()->assertJsonPath('message', 'Invitation envoyée à Fatimata Kaboré.')->assertJsonPath('data.invitations.0.nom_complet', 'Fatimata Kaboré');
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $fatimata->id])->assertStatus(409);
        $this->getJson("/api/v1/equipes/{$equipe}/invitables")->assertOk()->assertJsonCount(0, 'data');
        Notification::assertSentTo($fatimata, InvitationEquipeRecue::class);
        $this->assertSame(
            'Étudiant · Amadou Ouedraogo a invité Fatimata Kaboré dans Équipe · Les Bâtisseurs',
            JournalAuditResource::phrase(JournalAudit::where('action', 'INVITATION_EQUIPE')->firstOrFail()),
        );

        $this->changerDeSession($fatimata);
        $invitation = $this->getJson('/api/v1/invitations')->assertOk()
            ->assertJsonPath('data.0.equipe.nom', 'Les Bâtisseurs')
            ->assertJsonPath('data.0.invite_par', 'Amadou Ouedraogo')
            ->json('data.0.id');
        // Un membre non chef ne voit pas les invitations de l'équipe.
        $this->postJson("/api/v1/invitations/{$invitation}/reponse", ['accepter' => true])->assertOk();

        $this->getJson('/api/v1/equipes')->assertOk()
            ->assertJsonPath('data.0.membres.1.nom_complet', 'Fatimata Kaboré')
            ->assertJsonPath('data.0.je_suis_chef', false)
            ->assertJsonPath('data.0.invitations', []);
        Notification::assertSentTo($amadou, ReponseInvitationEquipe::class, fn (ReponseInvitationEquipe $n) => $n->acceptee);
        $this->assertDatabaseHas('journal_audit', ['action' => 'ACCEPTATION_INVITATION', 'utilisateur_id' => $fatimata->id]);
    }

    public function test_accepter_annule_les_autres_invitations(): void
    {
        $amadou = $this->etudiant('Amadou');
        $awa = $this->etudiant('Awa', 'Traoré');
        $fatimata = $this->etudiant('Fatimata', 'Kaboré');
        $e1 = $this->creerEquipe($amadou, 'Équipe A');
        $this->postJson("/api/v1/equipes/{$e1}/invitations", ['etudiant_id' => $fatimata->id])->assertOk();
        $this->changerDeSession($awa);
        $e2 = (string) $this->postJson('/api/v1/equipes', ['nom' => 'Équipe B', 'type_projet' => 'PFA'])->json('data.id');
        $this->postJson("/api/v1/equipes/{$e2}/invitations", ['etudiant_id' => $fatimata->id])->assertOk();

        $this->changerDeSession($fatimata);
        $invitations = $this->getJson('/api/v1/invitations')->assertJsonCount(2, 'data')->json('data');
        $this->postJson('/api/v1/invitations/'.$invitations[0]['id'].'/reponse', ['accepter' => true])->assertOk();
        $this->getJson('/api/v1/invitations')->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/invitations/'.$invitations[1]['id'].'/reponse', ['accepter' => true])->assertStatus(409);
    }

    public function test_seuls_les_camarades_de_classe_peuvent_etre_invites(): void
    {
        $autreClasse = Classe::create(['departement_id' => $this->departement->id, 'nom' => 'CI2 GI']);
        $equipe = $this->creerEquipe($this->etudiant('Amadou'));
        $ailleurs = $this->etudiant('Paul', 'Zongo', $autreClasse);
        $prof = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();

        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $ailleurs->id])->assertStatus(422)
            ->assertJsonPath('message', 'Seuls les étudiants de votre classe peuvent rejoindre cette équipe.');
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $prof->id])->assertStatus(422);
    }

    public function test_la_taille_maximale_du_departement_est_respectee(): void
    {
        RegleDepartement::create(['departement_id' => $this->departement->id, 'type_projet' => 'PFA', 'taille_equipe_max' => 2]);
        $equipe = $this->creerEquipe($this->etudiant('Amadou'));
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $this->etudiant('Awa')->id])->assertOk()->assertJsonPath('data.places_restantes', 0);
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $this->etudiant('Issa')->id])
            ->assertStatus(409)->assertJsonPath('code', 'CONFLIT');
    }

    public function test_seul_le_chef_gere_l_equipe(): void
    {
        $amadou = $this->etudiant('Amadou');
        $fatimata = $this->etudiant('Fatimata', 'Kaboré');
        $equipe = $this->creerEquipe($amadou);
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $fatimata->id]);
        MembreEquipe::query()->where('etudiant_id', $fatimata->id)->update(['statut' => StatutMembre::Acceptee, 'role' => 'MEMBRE']);

        $this->changerDeSession($fatimata);
        $this->patchJson("/api/v1/equipes/{$equipe}", ['nom' => 'Pirates'])->assertForbidden();
        $this->deleteJson("/api/v1/equipes/{$equipe}")->assertForbidden();
        $this->getJson("/api/v1/equipes/{$equipe}/invitables")->assertForbidden();

        $this->changerDeSession($this->etudiant('Intrus', 'Sana'));
        $this->getJson("/api/v1/equipes/{$equipe}")->assertForbidden();
    }

    public function test_designer_un_nouveau_chef_puis_retirer_et_quitter(): void
    {
        Notification::fake();
        $amadou = $this->etudiant('Amadou');
        $fatimata = $this->etudiant('Fatimata', 'Kaboré');
        $awa = $this->etudiant('Awa', 'Traoré');
        $equipe = $this->creerEquipe($amadou);
        foreach ([$fatimata, $awa] as $e) {
            $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $e->id]);
        }
        MembreEquipe::query()->where('statut', StatutMembre::EnAttente)->update(['statut' => StatutMembre::Acceptee, 'role' => 'MEMBRE']);
        $membreFatimata = MembreEquipe::where('etudiant_id', $fatimata->id)->firstOrFail()->id;
        $membreAwa = MembreEquipe::where('etudiant_id', $awa->id)->firstOrFail()->id;
        $membreAmadou = MembreEquipe::where('etudiant_id', $amadou->id)->firstOrFail()->id;

        // Le chef ne peut pas se retirer lui-même.
        $this->deleteJson("/api/v1/equipes/{$equipe}/membres/{$membreAmadou}")->assertStatus(409);

        $this->putJson("/api/v1/equipes/{$equipe}/chef", ['membre_id' => $membreFatimata])
            ->assertOk()->assertJsonPath('data.chef.nom_complet', 'Fatimata Kaboré')->assertJsonPath('data.je_suis_chef', false);
        Notification::assertSentTo($fatimata, NouveauChefEquipe::class);
        $this->assertDatabaseHas('journal_audit', ['action' => 'DESIGNATION_CHEF_EQUIPE']);
        $this->deleteJson("/api/v1/equipes/{$equipe}/membres/{$membreAwa}")->assertForbidden();

        $this->changerDeSession($fatimata);
        $this->deleteJson("/api/v1/equipes/{$equipe}/membres/{$membreAwa}")->assertOk();
        Notification::assertSentTo($awa, RetraitEquipe::class);

        $this->changerDeSession($amadou);
        $this->postJson("/api/v1/equipes/{$equipe}/quitter")->assertNoContent();
        $this->getJson('/api/v1/equipes')->assertJsonCount(0, 'data');
        // Libre de créer une nouvelle équipe.
        $this->postJson('/api/v1/equipes', ['nom' => 'Nouveau départ', 'type_projet' => 'PFA'])->assertCreated();
    }

    public function test_dissoudre_libere_les_membres(): void
    {
        $amadou = $this->etudiant('Amadou');
        $fatimata = $this->etudiant('Fatimata', 'Kaboré');
        $equipe = $this->creerEquipe($amadou);
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $fatimata->id]);

        $this->deleteJson("/api/v1/equipes/{$equipe}")->assertNoContent();
        $this->assertSame('DISSOUTE', Equipe::findOrFail($equipe)->statut->value);
        $this->assertDatabaseHas('membres_equipe', ['etudiant_id' => $fatimata->id, 'statut' => 'ANNULEE']);
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $fatimata->id])->assertForbidden();
        $this->postJson('/api/v1/equipes', ['nom' => 'Les Bâtisseurs', 'type_projet' => 'PFA'])->assertCreated();
    }

    public function test_une_invitation_d_un_autre_est_introuvable(): void
    {
        $equipe = $this->creerEquipe($this->etudiant('Amadou'));
        $this->postJson("/api/v1/equipes/{$equipe}/invitations", ['etudiant_id' => $this->etudiant('Fatimata')->id]);
        $invitation = MembreEquipe::where('statut', StatutMembre::EnAttente)->firstOrFail()->id;

        $this->changerDeSession($this->etudiant('Curieux', 'Sana'));
        $this->postJson("/api/v1/invitations/{$invitation}/reponse", ['accepter' => true])->assertNotFound();
    }

    public function test_le_chef_de_departement_voit_les_equipes_de_son_departement(): void
    {
        $this->creerEquipe($this->etudiant('Amadou'), 'Les Bâtisseurs');
        $autreDep = Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']);
        $this->changerDeSession($this->etudiant('Paul', 'Zongo', Classe::create(['departement_id' => $autreDep->id, 'nom' => 'CI1 GE'])));
        $this->postJson('/api/v1/equipes', ['nom' => 'Solaire', 'type_projet' => 'PFA'])->assertCreated();

        $chef = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();
        Enseignant::create(['utilisateur_id' => $chef->id, 'departement_id' => $this->departement->id]);
        ChefDepartement::create(['departement_id' => $this->departement->id, 'enseignant_id' => $chef->id, 'date_debut' => now()]);
        $this->changerDeSession($chef);
        $this->getJson('/api/v1/equipes/departement')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.nom', 'Les Bâtisseurs');

        $this->changerDeSession(Utilisateur::factory()->profil(TypeProfil::Enseignant)->create());
        $this->getJson('/api/v1/equipes/departement')->assertForbidden();

        $this->changerDeSession(Utilisateur::factory()->profil(TypeProfil::Administrateur)->create());
        $this->getJson('/api/v1/equipes/departement')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_l_admin_fixe_la_taille_des_equipes(): void
    {
        $this->connecterAdmin();
        $this->putJson("/api/v1/admin/departements/{$this->departement->id}/regles", ['regles' => [['type_projet' => 'PFA', 'taille_equipe_max' => 3], ['type_projet' => 'PFE', 'taille_equipe_max' => 2]]])
            ->assertOk()->assertJsonPath('data.regles.0.taille_equipe_max', 3)->assertJsonPath('data.regles.1.taille_equipe_max', 2);
        $this->putJson("/api/v1/admin/departements/{$this->departement->id}/regles", ['regles' => [['type_projet' => 'PFA', 'taille_equipe_max' => 0]]])->assertStatus(422);
        $this->assertDatabaseHas('journal_audit', ['action' => 'MODIFICATION_REGLES_DEPARTEMENT']);
    }

    public function test_tableau_de_bord_etudiant(): void
    {
        $amadou = $this->etudiant('Amadou');
        $this->connecter($amadou);
        $this->getJson('/api/v1/me/tableau-de-bord')->assertOk()->assertJsonPath('data.etat_projets.statut', 'SANS_EQUIPE');

        $this->postJson('/api/v1/equipes', ['nom' => 'Les Bâtisseurs', 'type_projet' => 'PFA'])->assertCreated();
        $this->getJson('/api/v1/me/tableau-de-bord')->assertOk()
            ->assertJsonPath('data.etat_projets.statut', 'EQUIPE_FORMEE')
            ->assertJsonPath('data.etat_projets.equipe.nom', 'Les Bâtisseurs')
            ->assertJsonPath('data.depense_reelle', null)
            ->assertJsonPath('data.activite_recente.0.phrase', 'Étudiant · Amadou Ouedraogo a créé Équipe · Les Bâtisseurs');
    }
}
