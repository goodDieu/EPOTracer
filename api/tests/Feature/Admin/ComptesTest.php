<?php

namespace Tests\Feature\Admin;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Departement;
use App\Models\Laboratoire;
use App\Models\Utilisateur;
use App\Notifications\CompteActive;
use App\Notifications\InvitationCompte;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ComptesTest extends TestCase
{
    private const PAR_DEFAUT = 'Bienvenue-EPO-2026!';

    private function definirParDefaut(): void
    {
        $this->putJson('/api/v1/me/mot-de-passe-par-defaut', [
            'current_password' => self::MOT_DE_PASSE,
            'password' => self::PAR_DEFAUT,
            'password_confirmation' => self::PAR_DEFAUT,
        ])->assertOk();
    }

    public function test_le_mot_de_passe_par_defaut_n_est_jamais_renvoye(): void
    {
        $this->connecterAdmin();
        $this->getJson('/api/v1/me/mot-de-passe-par-defaut')->assertOk()->assertJsonPath('data.defini', false);

        $this->putJson('/api/v1/me/mot-de-passe-par-defaut', [
            'current_password' => 'mauvais', 'password' => 'faible', 'password_confirmation' => 'faible',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password', 'password']);

        $this->definirParDefaut();
        $reponse = $this->getJson('/api/v1/me/mot-de-passe-par-defaut')->assertOk()->assertJsonPath('data.defini', true);
        $this->assertStringNotContainsString(self::PAR_DEFAUT, (string) $reponse->getContent());
        $this->assertArrayNotHasKey('mot_de_passe_par_defaut', (array) $reponse->json('data'));
        $this->assertDatabaseHas('journal_audit', ['action' => 'DEFINITION_MOT_DE_PASSE_PAR_DEFAUT']);
    }

    public function test_seul_un_admin_definit_un_mot_de_passe_par_defaut(): void
    {
        $this->connecter(Utilisateur::factory()->create());
        $this->getJson('/api/v1/me/mot-de-passe-par-defaut')->assertForbidden();
    }

    public function test_creer_un_enseignant_avec_le_mot_de_passe_par_defaut(): void
    {
        Notification::fake();
        $this->connecterAdmin();
        $this->definirParDefaut();
        $gl = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);

        $this->postJson('/api/v1/admin/comptes', ['nom' => 'Traoré', 'prenom' => 'Awa', 'email' => 'awa@exemple.bf', 'type_profil' => 'ENSEIGNANT'])
            ->assertStatus(422)->assertJsonValidationErrors('departement_id');

        $this->postJson('/api/v1/admin/comptes', [
            'nom' => 'Traoré', 'prenom' => 'Awa', 'email' => 'Awa@Exemple.bf', 'type_profil' => 'ENSEIGNANT',
            'departement_id' => $gl->id, 'grade' => 'Maître-assistant',
        ])->assertCreated()
            ->assertJsonPath('data.nom_complet', 'Awa Traoré')
            ->assertJsonPath('data.statut.code', 'ACTIF')
            ->assertJsonPath('data.invitation_en_cours', true)
            ->assertJsonPath('data.departement.nom', 'Génie Logiciel')
            ->assertJsonPath('data.enseignant.grade', 'Maître-assistant');

        $awa = Utilisateur::where('email', 'awa@exemple.bf')->firstOrFail();
        $this->assertTrue($awa->doit_changer_mot_de_passe);
        $this->assertEqualsWithDelta(7 * 24 * 3600, now()->diffInSeconds($awa->mot_de_passe_expire_le), 60);

        Notification::assertSentTo($awa, InvitationCompte::class, function (InvitationCompte $n) use ($awa): bool {
            $mail = $n->toMail($awa);
            $texte = implode(' ', [...$mail->introLines, ...$mail->outroLines]);

            return ! str_contains($texte, self::PAR_DEFAUT) && str_contains((string) $mail->actionUrl, '/connexion');
        });

        // L'enseignant se connecte avec le mot de passe par défaut et doit le changer.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/logout');
        $this->postJson('/api/v1/auth/login', ['email' => 'awa@exemple.bf', 'password' => self::PAR_DEFAUT])
            ->assertOk()->assertJsonPath('data.doit_changer_mot_de_passe', true);
    }

    public function test_sans_mot_de_passe_par_defaut_la_creation_est_refusee_clairement(): void
    {
        $this->connecterAdmin();

        $this->postJson('/api/v1/admin/comptes', ['nom' => 'Compaoré', 'prenom' => 'Mariam', 'email' => 'm@exemple.bf', 'type_profil' => 'CSAF'])
            ->assertStatus(422)->assertJsonPath('code', 'MOT_DE_PASSE_PAR_DEFAUT_ABSENT');

        $this->postJson('/api/v1/admin/comptes', ['nom' => 'Compaoré', 'prenom' => 'Mariam', 'email' => 'm@exemple.bf', 'type_profil' => 'CSAF', 'password' => 'Provisoire-2026!'])
            ->assertCreated();
    }

    public function test_creer_un_etudiant_et_un_responsable_de_laboratoire(): void
    {
        $this->connecterAdmin();
        $this->definirParDefaut();
        $gl = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);
        $labo = Laboratoire::create(['nom' => 'Labo électronique', 'code' => 'LE']);

        $this->postJson('/api/v1/admin/comptes', ['nom' => 'Ouedraogo', 'prenom' => 'Amadou', 'email' => 'a@exemple.bf', 'type_profil' => 'ETUDIANT', 'departement_id' => $gl->id])
            ->assertStatus(422)->assertJsonValidationErrors('ine');

        $this->postJson('/api/v1/admin/comptes', ['nom' => 'Ouedraogo', 'prenom' => 'Amadou', 'email' => 'a@exemple.bf', 'type_profil' => 'ETUDIANT', 'departement_id' => $gl->id, 'ine' => 'n01234520231'])
            ->assertCreated()->assertJsonPath('data.etudiant.ine', 'N01234520231');

        $this->postJson('/api/v1/admin/comptes', ['nom' => 'Zongo', 'prenom' => 'Paul', 'email' => 'p@exemple.bf', 'type_profil' => 'RESPONSABLE_LABORATOIRE', 'laboratoire_ids' => [$labo->id]])
            ->assertCreated()->assertJsonPath('data.laboratoires.0.nom', 'Labo électronique');
    }

    public function test_lister_et_filtrer_les_comptes(): void
    {
        $this->connecterAdmin();
        Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['nom' => 'Traoré', 'prenom' => 'Awa']);
        Utilisateur::factory()->statut(StatutCompte::EnAttenteActivation)->create(['nom' => 'Kaboré', 'prenom' => 'Fatimata']);

        $this->getJson('/api/v1/admin/comptes?profil=ENSEIGNANT')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.nom_complet', 'Awa Traoré');
        $this->getJson('/api/v1/admin/comptes?statut=EN_ATTENTE_ACTIVATION')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/comptes?q=fatimata kab')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/comptes?profil=INCONNU')->assertStatus(422);
        $this->getJson('/api/v1/admin/comptes/compteurs')->assertOk()->assertJsonPath('data.EN_ATTENTE_ACTIVATION', 1);
    }

    public function test_activer_un_compte_en_attente_le_previent(): void
    {
        Notification::fake();
        $this->connecterAdmin();
        $compte = Utilisateur::factory()->statut(StatutCompte::EnAttenteActivation)->create(['prenom' => 'Fatimata', 'nom' => 'Kaboré']);

        $this->patchJson("/api/v1/admin/comptes/{$compte->id}/statut", ['statut' => 'EN_ATTENTE_CONFIRMATION'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/comptes/{$compte->id}/statut", ['statut' => 'ACTIF'])->assertOk()->assertJsonPath('data.statut.code', 'ACTIF');

        Notification::assertSentTo($compte, CompteActive::class);
        $this->assertDatabaseHas('journal_audit', ['action' => 'ACTIVATION_COMPTE', 'sujet_libelle' => 'Étudiant · Fatimata Kaboré']);

        $this->patchJson("/api/v1/admin/comptes/{$compte->id}/statut", ['statut' => 'DESACTIVE'])->assertOk();
        $this->assertSame(StatutCompte::Desactive, $compte->fresh()?->statut);
    }

    public function test_un_admin_ne_peut_ni_se_desactiver_ni_se_supprimer(): void
    {
        $admin = $this->connecterAdmin();

        $this->patchJson("/api/v1/admin/comptes/{$admin->id}/statut", ['statut' => 'DESACTIVE'])->assertForbidden();
        $this->deleteJson("/api/v1/admin/comptes/{$admin->id}")->assertForbidden();
    }

    public function test_supprimer_un_compte_le_rend_inutilisable(): void
    {
        $this->connecterAdmin();
        $compte = Utilisateur::factory()->create(['email' => 'parti@exemple.bf']);

        $this->deleteJson("/api/v1/admin/comptes/{$compte->id}")->assertNoContent();
        $this->assertSoftDeleted('utilisateurs', ['id' => $compte->id]);
        $this->getJson("/api/v1/admin/comptes/{$compte->id}")->assertNotFound();

        // L'adresse redevient disponible.
        $this->assertDatabaseHas('journal_audit', ['action' => 'SUPPRESSION_COMPTE', 'sujet_id' => $compte->id]);
        Utilisateur::factory()->create(['email' => 'parti@exemple.bf']);
    }

    public function test_renvoyer_l_invitation_prolonge_le_mot_de_passe_provisoire(): void
    {
        Notification::fake();
        $this->connecterAdmin();
        $compte = Utilisateur::factory()->doitChangerMotDePasse()->create(['mot_de_passe_expire_le' => now()->subDay()]);
        $sansInvitation = Utilisateur::factory()->create();

        $this->getJson("/api/v1/admin/comptes/{$compte->id}")->assertOk()->assertJsonPath('data.invitation_expiree', true);
        $this->postJson("/api/v1/admin/comptes/{$compte->id}/invitation")->assertOk()->assertJsonPath('data.invitation_expiree', false);
        $this->postJson("/api/v1/admin/comptes/{$sansInvitation->id}/invitation")->assertStatus(409);

        Notification::assertSentTo($compte, InvitationCompte::class);
        $this->assertTrue($compte->fresh()?->mot_de_passe_expire_le?->isFuture());
    }

    public function test_modifier_un_compte(): void
    {
        $this->connecterAdmin();
        $compte = Utilisateur::factory()->create(['nom' => 'Kabore']);
        $autre = Utilisateur::factory()->create();

        $this->patchJson("/api/v1/admin/comptes/{$compte->id}", ['email' => $autre->email])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->patchJson("/api/v1/admin/comptes/{$compte->id}", ['type_profil' => 'ADMINISTRATEUR'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/comptes/{$compte->id}", ['nom' => 'Kaboré'])->assertOk()->assertJsonPath('data.nom', 'Kaboré');
        $this->assertDatabaseHas('journal_audit', ['action' => 'MODIFICATION_COMPTE', 'sujet_id' => $compte->id]);
    }

    public function test_un_non_admin_ne_gere_pas_les_comptes(): void
    {
        $this->connecter(Utilisateur::factory()->profil(TypeProfil::Csaf)->create());
        $this->getJson('/api/v1/admin/comptes')->assertForbidden();
        $this->postJson('/api/v1/admin/comptes', [])->assertForbidden();
    }
}
