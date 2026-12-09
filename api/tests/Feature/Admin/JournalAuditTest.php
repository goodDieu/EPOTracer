<?php

namespace Tests\Feature\Admin;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Tests\TestCase;

class JournalAuditTest extends TestCase
{
    public function test_chaque_entree_se_lit_comme_une_phrase(): void
    {
        $this->connecterAdmin(['prenom' => 'Zakaria', 'nom' => 'Ganamtore']);
        $compte = Utilisateur::factory()->statut(StatutCompte::EnAttenteActivation)->create(['prenom' => 'Fatimata', 'nom' => 'Kaboré']);
        $this->patchJson("/api/v1/admin/comptes/{$compte->id}/statut", ['statut' => 'ACTIF'])->assertOk();

        $this->getJson('/api/v1/admin/journal-audit?action=ACTIVATION_COMPTE')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.phrase', 'Administrateur · Zakaria Ganamtore a activé le compte de Étudiant · Fatimata Kaboré')
            ->assertJsonPath('data.0.acteur', 'Administrateur · Zakaria Ganamtore')
            ->assertJsonPath('data.0.objet.id', $compte->id)
            ->assertJsonPath('data.0.differences.0.champ', 'Statut')
            ->assertJsonPath('data.0.differences.0.avant', 'En attente d\'activation')
            ->assertJsonPath('data.0.differences.0.apres', 'Actif')
            ->assertJsonPath('data.0.origine.ip', '127.0.0.1');
    }

    public function test_filtres_personne_et_periode(): void
    {
        $admin = $this->connecterAdmin();
        $this->travel(-10)->days();
        JournalAudit::create(['action' => ActionAudit::Connexion, 'acteur_libelle' => 'Ancien']);
        $this->travelBack();

        $this->getJson('/api/v1/admin/journal-audit?du='.now()->subDay()->toDateString())->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/journal-audit?utilisateur_id='.$admin->id)->assertOk()->assertJsonPath('data.0.action.code', 'CONNEXION');
        $this->getJson('/api/v1/admin/journal-audit?action=INCONNUE')->assertStatus(422);
        $this->getJson('/api/v1/admin/journal-audit/filtres')->assertOk()->assertJsonPath('data.actions.0.code', 'CONNEXION');
    }

    public function test_les_phrases_sans_acteur_restent_claires(): void
    {
        $this->connecterAdmin();
        $cible = Utilisateur::factory()->create(['prenom' => 'Awa', 'nom' => 'Traoré']);
        app(JournalAuditService::class)->enregistrer(ActionAudit::ConnexionEchouee, null, $cible);

        $this->getJson('/api/v1/admin/journal-audit?action=CONNEXION_ECHOUEE')
            ->assertOk()->assertJsonPath('data.0.phrase', 'Échec de connexion au compte de Étudiant · Awa Traoré')
            ->assertJsonPath('data.0.acteur', 'Système');
    }

    public function test_export_csv_et_excel_journalise(): void
    {
        $this->connecterAdmin(['prenom' => 'Zakaria', 'nom' => 'Ganamtore']);

        $csv = $this->get('/api/v1/admin/journal-audit/export?format=csv')->assertOk();
        $contenu = (string) $csv->streamedContent();
        $this->assertStringContainsString('Date;Qui;Action;Description', $contenu);
        $this->assertStringContainsString('Administrateur · Zakaria Ganamtore s\'est connecté(e)', $contenu);

        $this->get('/api/v1/admin/journal-audit/export?format=xlsx')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertDatabaseHas('journal_audit', ['action' => 'EXPORT_JOURNAL']);
    }

    public function test_journal_reserve_a_l_administration(): void
    {
        $this->connecter(Utilisateur::factory()->profil(TypeProfil::Enseignant)->create());
        $this->getJson('/api/v1/admin/journal-audit')->assertForbidden();
        $this->get('/api/v1/admin/journal-audit/export')->assertForbidden();
    }

    public function test_tableau_de_bord_administration(): void
    {
        $this->connecterAdmin();
        Utilisateur::factory()->statut(StatutCompte::EnAttenteActivation)->create(['prenom' => 'Fatimata', 'nom' => 'Kaboré']);

        $this->getJson('/api/v1/admin/tableau-de-bord')
            ->assertOk()
            ->assertJsonPath('data.comptes.total', 2)
            ->assertJsonPath('data.en_attente.0.nom_complet', 'Fatimata Kaboré')
            ->assertJsonPath('data.liste_officielle.total', 0)
            ->assertJsonStructure(['data' => ['comptes' => ['par_statut', 'par_profil', 'invitations_expirees'], 'organisation', 'activite_recente', 'prochaines_echeances']]);
    }
}
