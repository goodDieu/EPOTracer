<?php

namespace Tests\Feature\Admin;

use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganisationTest extends TestCase
{
    private function departement(string $nom = 'Génie Logiciel', string $code = 'GL'): Departement
    {
        return Departement::create(['nom' => $nom, 'code' => $code]);
    }

    private function enseignant(Departement $departement, string $prenom = 'Awa', string $nom = 'Traoré'): Utilisateur
    {
        $enseignant = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['prenom' => $prenom, 'nom' => $nom]);
        Enseignant::create(['utilisateur_id' => $enseignant->id, 'departement_id' => $departement->id]);

        return $enseignant;
    }

    public function test_seul_l_administrateur_gere_l_organisation(): void
    {
        $this->connecter(Utilisateur::factory()->profil(TypeProfil::Enseignant)->create());

        $this->getJson('/api/v1/admin/departements')->assertForbidden()->assertJsonPath('code', 'ACCES_REFUSE');
        $this->postJson('/api/v1/admin/departements', ['nom' => 'X', 'code' => 'X'])->assertForbidden();
    }

    public function test_les_routes_admin_exigent_une_session(): void
    {
        $this->getJson('/api/v1/admin/departements')->assertUnauthorized();
    }

    public function test_creer_modifier_et_lister_un_departement_avec_journal(): void
    {
        $admin = $this->connecterAdmin(['prenom' => 'Zakaria', 'nom' => 'Ganamtore']);

        $id = $this->postJson('/api/v1/admin/departements', ['nom' => 'Génie Logiciel', 'code' => 'GL'])
            ->assertCreated()
            ->assertJsonPath('data.nom', 'Génie Logiciel')
            ->assertJsonPath('data.chef', null)
            ->json('data.id');

        $this->postJson('/api/v1/admin/departements', ['nom' => 'Génie Logiciel', 'code' => 'GL'])
            ->assertStatus(422)->assertJsonValidationErrors(['nom', 'code']);

        $this->patchJson("/api/v1/admin/departements/{$id}", ['nom' => 'Génie logiciel et SI'])
            ->assertOk()->assertJsonPath('data.nom', 'Génie logiciel et SI');

        $this->getJson('/api/v1/admin/departements?q=logiciel')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'GL');

        $modification = JournalAudit::where('action', 'MODIFICATION')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $modification->utilisateur_id);
        $this->assertSame(['nom' => 'Génie Logiciel'], $modification->avant);
        $this->assertSame(['nom' => 'Génie logiciel et SI'], $modification->apres);
    }

    public function test_un_departement_utilise_ne_peut_pas_etre_supprime(): void
    {
        $this->connecterAdmin();
        $departement = $this->departement();
        Filiere::create(['departement_id' => $departement->id, 'nom' => 'Informatique']);

        $this->deleteJson("/api/v1/admin/departements/{$departement->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONFLIT');

        $vide = $this->departement('Électronique', 'EL');
        $this->deleteJson("/api/v1/admin/departements/{$vide->id}")->assertNoContent();
        $this->assertDatabaseMissing('departements', ['id' => $vide->id]);
    }

    public function test_filieres_et_classes_restent_dans_leur_departement(): void
    {
        $this->connecterAdmin();
        $gl = $this->departement();
        $el = $this->departement('Électronique', 'EL');

        $filiere = $this->postJson('/api/v1/admin/filieres', ['departement_id' => $gl->id, 'nom' => 'Informatique'])
            ->assertCreated()->assertJsonPath('data.departement.nom', 'Génie Logiciel')->json('data.id');

        $this->postJson('/api/v1/admin/classes', ['departement_id' => $el->id, 'filiere_id' => $filiere, 'nom' => 'L3'])
            ->assertStatus(422)->assertJsonValidationErrors('filiere_id');

        $this->postJson('/api/v1/admin/classes', ['departement_id' => $gl->id, 'filiere_id' => $filiere, 'nom' => 'L3 GL'])
            ->assertCreated()->assertJsonPath('data.filiere.nom', 'Informatique');

        // Filière obligatoire ; nom unique dans la filière seulement.
        $this->postJson('/api/v1/admin/classes', ['departement_id' => $gl->id, 'nom' => 'L3 GL'])
            ->assertStatus(422)->assertJsonValidationErrors('filiere_id');
        $this->postJson('/api/v1/admin/classes', ['filiere_id' => $filiere, 'nom' => 'L3 GL'])
            ->assertStatus(422)->assertJsonValidationErrors('nom');
        $reseaux = $this->postJson('/api/v1/admin/filieres', ['departement_id' => $gl->id, 'nom' => 'Réseaux'])->json('data.id');
        $this->postJson('/api/v1/admin/classes', ['filiere_id' => $reseaux, 'nom' => 'L3 GL'])->assertCreated()
            ->assertJsonPath('data.departement.nom', 'Génie Logiciel');

        $this->getJson("/api/v1/admin/classes?departement_id={$gl->id}")->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson("/api/v1/admin/classes?filiere_id={$filiere}")->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_designer_un_chef_de_departement_cloture_le_precedent(): void
    {
        $this->connecterAdmin();
        $gl = $this->departement();
        $el = $this->departement('Électronique', 'EL');
        $awa = $this->enseignant($gl);
        $paul = $this->enseignant($gl, 'Paul', 'Zongo');
        $autre = $this->enseignant($el, 'Issa', 'Kaboré');

        $this->putJson("/api/v1/admin/departements/{$gl->id}/chef", ['enseignant_id' => $autre->id])
            ->assertStatus(422)->assertJsonValidationErrors('enseignant_id');

        $this->putJson("/api/v1/admin/departements/{$gl->id}/chef", ['enseignant_id' => $awa->id, 'date_debut' => '2026-09-01'])
            ->assertOk()->assertJsonPath('data.chef.nom_complet', 'Awa Traoré');

        $this->putJson("/api/v1/admin/departements/{$gl->id}/chef", ['enseignant_id' => $paul->id])
            ->assertOk()->assertJsonPath('data.chef.nom_complet', 'Paul Zongo');

        $this->assertDatabaseCount('chefs_departement', 2);
        $this->assertSame($gl->id, $paul->fresh()?->departementDirigeId());
        $this->assertNull($awa->fresh()?->departementDirigeId());
        $this->assertDatabaseHas('journal_audit', ['action' => 'DESIGNATION_CHEF_DEPARTEMENT', 'sujet_libelle' => 'Département · Génie Logiciel']);
    }

    public function test_annees_universitaires_une_seule_ouverte(): void
    {
        $this->connecterAdmin();
        $premiere = $this->postJson('/api/v1/admin/annees-academiques', ['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31'])
            ->assertCreated()->assertJsonPath('data.statut.code', 'PREPARATION')->json('data.id');
        $seconde = $this->postJson('/api/v1/admin/annees-academiques', ['libelle' => '2026-2027', 'date_debut' => '2026-10-01', 'date_fin' => '2027-07-31'])
            ->assertCreated()->json('data.id');

        $this->postJson('/api/v1/admin/annees-academiques', ['libelle' => '2026', 'date_debut' => '2026-10-01', 'date_fin' => '2026-01-01'])
            ->assertStatus(422)->assertJsonValidationErrors(['libelle', 'date_fin']);

        $this->postJson("/api/v1/admin/annees-academiques/{$premiere}/ouvrir")->assertOk()->assertJsonPath('data.statut.code', 'OUVERTE');
        $this->postJson("/api/v1/admin/annees-academiques/{$seconde}/ouvrir")->assertOk();

        $this->assertSame('CLOTUREE', AnneeAcademique::query()->whereKey($premiere)->firstOrFail()->statut->value);
        $this->assertSame('2026-2027', AnneeAcademique::ouverte()?->libelle);

        $this->deleteJson("/api/v1/admin/annees-academiques/{$seconde}")->assertStatus(409);
        $this->postJson("/api/v1/admin/annees-academiques/{$premiere}/cloturer")->assertStatus(409);
        $this->postJson("/api/v1/admin/annees-academiques/{$seconde}/cloturer")->assertOk()->assertJsonPath('data.statut.code', 'CLOTUREE');
    }

    public function test_laboratoires_et_responsables(): void
    {
        $this->connecterAdmin();
        $responsable = Utilisateur::factory()->profil(TypeProfil::ResponsableLaboratoire)->create(['prenom' => 'Paul', 'nom' => 'Zongo']);
        $etudiant = Utilisateur::factory()->create();

        $labo = $this->postJson('/api/v1/admin/laboratoires', ['nom' => 'Laboratoire d\'électronique', 'code' => 'LABEL'])
            ->assertCreated()->json('data.id');

        $this->putJson("/api/v1/admin/laboratoires/{$labo}/responsables", ['responsable_ids' => [$etudiant->id]])
            ->assertStatus(422);

        $this->putJson("/api/v1/admin/laboratoires/{$labo}/responsables", ['responsable_ids' => [$responsable->id]])
            ->assertOk()->assertJsonPath('data.responsables.0.nom_complet', 'Paul Zongo');

        $this->assertDatabaseHas('journal_audit', ['action' => 'AFFECTATION_RESPONSABLES_LABORATOIRE']);
    }

    public function test_instituts(): void
    {
        $this->connecterAdmin();
        $id = $this->postJson('/api/v1/admin/instituts', ['nom' => 'Institut Supérieur d\'Informatique', 'code' => 'ISI'])->assertCreated()->json('data.id');
        $this->departement()->forceFill(['institut_id' => $id])->save();

        $this->getJson('/api/v1/admin/instituts')->assertOk()->assertJsonPath('data.0.nombre_departements', 1);
        $this->deleteJson("/api/v1/admin/instituts/{$id}")->assertStatus(409);
    }

    public function test_reglages_et_logo_de_l_etablissement(): void
    {
        Storage::fake('local');
        $this->getJson('/api/v1/etablissement')->assertOk()->assertJsonPath('data.logo_url', null);

        $this->connecterAdmin();
        $this->putJson('/api/v1/admin/etablissement', [
            'nom' => 'École Polytechnique de Ouagadougou', 'sigle' => 'EPO', 'pays' => 'Burkina Faso',
            'ministere' => 'Ministère de l\'Enseignement supérieur', 'email_expediteur' => 'pas-un-email',
        ])->assertStatus(422)->assertJsonValidationErrors('email_expediteur');

        $this->putJson('/api/v1/admin/etablissement', [
            'nom' => 'École Polytechnique de Ouagadougou', 'sigle' => 'EPO', 'pays' => 'Burkina Faso',
        ])->assertOk()->assertJsonPath('data.sigle', 'EPO');

        $this->post('/api/v1/admin/etablissement/logo', ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])
            ->assertStatus(422);
        $this->post('/api/v1/admin/etablissement/logo', ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])
            ->assertOk();

        $url = (string) $this->getJson('/api/v1/etablissement')->json('data.logo_url');
        $this->assertStringStartsWith('/api/v1/etablissement/logo', $url);
        $this->get('/api/v1/etablissement/logo')->assertOk();
    }

    public function test_listes_paginees_et_triees(): void
    {
        $this->connecterAdmin();
        foreach (['Chimie' => 'CH', 'Biologie' => 'BI', 'Agronomie' => 'AG'] as $nom => $code) {
            $this->departement($nom, $code);
        }

        $this->getJson('/api/v1/admin/departements?par_page=2&tri=-nom')
            ->assertOk()
            ->assertJsonPath('data.0.nom', 'Chimie')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/v1/admin/departements?tri=colonne_inexistante')->assertOk()->assertJsonPath('data.0.nom', 'Agronomie');
    }

    public function test_classe_utilisee_par_un_etudiant_protegee(): void
    {
        $this->connecterAdmin();
        $departement = $this->departement();
        $classe = $this->classe($departement->id, 'L3 GL');
        EtudiantAutorise::create(['ine' => 'N0123456789', 'email' => 'a@exemple.bf', 'departement_id' => $departement->id, 'classe_id' => $classe->id]);

        $this->deleteJson("/api/v1/admin/classes/{$classe->id}")->assertStatus(409);
    }

    public function test_supprimer_le_compte_du_chef_met_fin_a_sa_fonction_sans_casser_la_liste(): void
    {
        $this->connecterAdmin();
        $departement = $this->departement();
        $chef = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['prenom' => 'Issouf', 'nom' => 'Kaboré']);
        Enseignant::create(['utilisateur_id' => $chef->id, 'departement_id' => $departement->id]);
        ChefDepartement::create(['departement_id' => $departement->id, 'enseignant_id' => $chef->id, 'date_debut' => now()->subYear()]);

        // Données existantes en production : chef toujours en fonction alors que son compte a été supprimé.
        $chef->delete();
        $this->getJson('/api/v1/admin/departements')->assertOk()->assertJsonPath('data.0.chef.nom_complet', 'Issouf Kaboré');

        // Désormais, supprimer le compte d'un chef clôt sa fonction.
        $chef->restore();
        $this->deleteJson("/api/v1/admin/comptes/{$chef->id}")->assertSuccessful();
        $this->assertNotNull(ChefDepartement::where('enseignant_id', $chef->id)->value('date_fin'));
        $this->getJson('/api/v1/admin/departements')->assertOk()->assertJsonPath('data.0.chef', null);
    }
}
