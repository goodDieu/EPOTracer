<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutMembre;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Echeance;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\Echeances;
use App\Services\EtatProjet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuiviTest extends TestCase
{
    private Departement $gi;

    private Utilisateur $chef;

    private Utilisateur $encadrant;

    private Utilisateur $amadou;

    private Utilisateur $fatimata;

    private Projet $projet;

    protected function setUp(): void
    {
        parent::setUp();
        $annee = AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $classe = Classe::create(['departement_id' => $this->gi->id, 'nom' => 'CI1 GI']);
        $this->chef = $this->enseignant('Issouf', 'Kaboré');
        ChefDepartement::create(['departement_id' => $this->gi->id, 'enseignant_id' => $this->chef->id, 'date_debut' => now()]);
        $this->encadrant = $this->enseignant('Awa', 'Traoré');

        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $this->gi->id, 'classe_id' => $classe->id, 'nom' => 'Les Bâtisseurs', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        [$this->amadou, $this->fatimata] = [$this->etudiant('Amadou', $classe), $this->etudiant('Fatimata', $classe)];
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $this->amadou->id, 'annee_id' => $annee->id, 'statut' => StatutMembre::Acceptee, 'role' => 'CHEF']);
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $this->fatimata->id, 'annee_id' => $annee->id, 'statut' => StatutMembre::Acceptee, 'role' => 'MEMBRE']);
        $sujet = Sujet::create(['departement_id' => $this->gi->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $this->encadrant->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE', 'titre' => 'Station météo connectée']);
        Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $this->encadrant->id, 'role' => 'ENCADRANT']);
        $this->projet = Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $sujet->id, 'annee_id' => $annee->id, 'departement_id' => $this->gi->id,
            'titre' => 'Station météo connectée', 'type_projet' => 'PFA', 'statut' => StatutProjet::Affecte, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);
    }

    private function enseignant(string $prenom, string $nom): Utilisateur
    {
        $u = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['prenom' => $prenom, 'nom' => $nom]);
        Enseignant::create(['utilisateur_id' => $u->id, 'departement_id' => $this->gi->id]);

        return $u;
    }

    private function etudiant(string $prenom, Classe $classe): Utilisateur
    {
        $u = Utilisateur::factory()->create(['prenom' => $prenom, 'nom' => 'Ouedraogo']);
        Etudiant::create(['utilisateur_id' => $u->id, 'ine' => 'N'.fake()->unique()->numerify('###########'), 'departement_id' => $this->gi->id, 'classe_id' => $classe->id]);

        return $u;
    }

    private function changer(Utilisateur $utilisateur): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($utilisateur);
    }

    public function test_echeances_du_departement(): void
    {
        $this->connecter($this->encadrant);
        $this->putJson('/api/v1/echeances', ['nature' => 'DEPOT_RAPPORT', 'type_projet' => 'PFA', 'date_limite' => now()->addMonth()->toDateString()])->assertForbidden();

        $this->changer($this->chef);
        $this->putJson('/api/v1/echeances', ['nature' => 'DEPOT_RAPPORT', 'type_projet' => 'PFA', 'date_limite' => now()->addMonth()->toDateString()])->assertOk();
        $this->putJson('/api/v1/echeances', ['nature' => 'INCONNUE', 'type_projet' => 'PFA', 'date_limite' => '2026-01-01'])->assertStatus(422);

        $this->changer($this->amadou);
        $this->getJson('/api/v1/echeances')->assertOk()->assertJsonPath('data.0.nature.libelle', 'Dépôt du rapport')->assertJsonPath('data.0.depassee', false);
        $this->getJson('/api/v1/me/tableau-de-bord')->assertOk()->assertJsonPath('data.prochaines_echeances.0.libelle', 'Dépôt du rapport (PFA)');
    }

    public function test_une_echeance_depassee_bloque_le_choix_du_sujet(): void
    {
        Echeance::create(['annee_id' => $this->projet->annee_id, 'departement_id' => $this->gi->id, 'nature' => 'CHOIX_SUJET', 'type_projet' => 'PFA', 'date_limite' => now()->subDays(2)]);
        $this->expectException(ApiException::class);
        app(Echeances::class)->verifier($this->gi->id, TypeProjet::Pfa, $this->projet->annee_id, 'CHOIX_SUJET');
    }

    public function test_rencontre_et_compte_rendu_avec_cycle_d_examen(): void
    {
        Notification::fake();
        $this->connecter($this->amadou);
        $this->postJson('/api/v1/rencontres', ['projet_id' => $this->projet->id, 'objet' => 'Point d\'avancement', 'forme' => 'PRESENTIEL', 'date_prevue' => now()->subDay()->toIso8601String()])
            ->assertStatus(422);
        $id = $this->postJson('/api/v1/rencontres', ['projet_id' => $this->projet->id, 'objet' => 'Point d\'avancement', 'forme' => 'PRESENTIEL', 'lieu' => 'Salle B12', 'date_prevue' => now()->addDays(3)->toIso8601String()])
            ->assertCreated()->assertJsonPath('data.enseignant.nom_complet', 'Awa Traoré')->assertJsonCount(2, 'data.participants')->json('data.id');
        Notification::assertSentTo($this->encadrant, Alerte::class);
        $this->getJson('/api/v1/me/tableau-de-bord')->assertJsonPath('data.rencontres.a_venir', 1);

        $intrus = $this->etudiant('Intrus', Classe::firstOrFail());
        $this->changer($intrus);
        $this->postJson("/api/v1/rencontres/{$id}/annuler", ['motif' => 'Je ne peux pas'])->assertForbidden();

        $this->changer($this->encadrant);
        $this->patchJson("/api/v1/rencontres/{$id}/report", ['date_prevue' => now()->addDays(5)->toIso8601String(), 'motif' => 'Conseil de département.'])->assertOk()->assertJsonPath('data.statut.code', 'REPORTEE');
        $this->postJson("/api/v1/rencontres/{$id}/terminer", ['presences' => [$this->amadou->id => true, $this->fatimata->id => false]])->assertOk()
            ->assertJsonPath('data.statut.code', 'TERMINEE')->assertJsonPath('data.participants.1.present', false);

        $this->changer($this->fatimata);
        $this->postJson("/api/v1/rencontres/{$id}/compte-rendu/soumettre")->assertStatus(409);
        $this->putJson("/api/v1/rencontres/{$id}/compte-rendu", ['grandes_lignes' => 'Revue du prototype.', 'etat_satisfaction' => 'SATISFAISANT'])->assertOk()
            ->assertJsonPath('data.compte_rendu.statut.code', 'BROUILLON');
        $this->postJson("/api/v1/rencontres/{$id}/compte-rendu/soumettre")->assertOk()->assertJsonPath('data.compte_rendu.statut.code', 'SOUMIS');
        $this->putJson("/api/v1/rencontres/{$id}/compte-rendu", ['grandes_lignes' => 'Tentative après soumission.'])->assertStatus(409);

        $this->changer($this->encadrant);
        $this->postJson("/api/v1/rencontres/{$id}/compte-rendu/examen", ['decision' => 'MODIFICATION_DEMANDEE'])->assertStatus(422);
        $this->postJson("/api/v1/rencontres/{$id}/compte-rendu/examen", ['decision' => 'MODIFICATION_DEMANDEE', 'commentaire' => 'Ajoutez les décisions prises.'])
            ->assertOk()->assertJsonPath('data.compte_rendu.statut.code', 'MODIFICATION_DEMANDEE');

        $this->changer($this->amadou);
        $this->putJson("/api/v1/rencontres/{$id}/compte-rendu", ['grandes_lignes' => 'Revue du prototype. Décision : commander les capteurs.'])->assertOk();
        $this->postJson("/api/v1/rencontres/{$id}/compte-rendu/soumettre")->assertOk()->assertJsonPath('data.compte_rendu.revision', 2);

        $this->changer($this->encadrant);
        $this->postJson("/api/v1/rencontres/{$id}/compte-rendu/examen", ['decision' => 'APPROUVE'])->assertOk()
            ->assertJsonPath('data.compte_rendu.statut.code', 'APPROUVE')
            ->assertJsonCount(2, 'data.compte_rendu.versions')
            ->assertJsonPath('data.compte_rendu.versions.1.decision', 'Modification demandée')
            ->assertJsonPath('data.compte_rendu.versions.1.commentaire_enseignant', 'Ajoutez les décisions prises.');
        $this->getJson('/api/v1/me/tableau-de-bord')->assertJsonPath('data.rencontres.passees', 1);
    }

    public function test_soutenance_planifiee_annulee_puis_tenue(): void
    {
        $examinateur = $this->enseignant('Paul', 'Zongo');
        $jury = [['enseignant_id' => $this->chef->id, 'role' => 'PRESIDENT'], ['enseignant_id' => $examinateur->id, 'role' => 'EXAMINATEUR']];
        $this->connecter($this->encadrant);
        $this->postJson("/api/v1/projets/{$this->projet->id}/soutenance", ['date' => now()->addWeek()->toIso8601String(), 'lieu' => 'Amphi A', 'jury' => $jury])->assertForbidden();

        $this->changer($this->chef);
        $this->postJson("/api/v1/projets/{$this->projet->id}/soutenance", ['date' => now()->addWeek()->toIso8601String(), 'lieu' => 'Amphi A', 'jury' => [['enseignant_id' => $examinateur->id, 'role' => 'EXAMINATEUR'], ['enseignant_id' => $this->chef->id, 'role' => 'EXAMINATEUR']]])
            ->assertStatus(422);
        $id = $this->postJson("/api/v1/projets/{$this->projet->id}/soutenance", ['date' => now()->addWeek()->toIso8601String(), 'lieu' => 'Amphi A', 'jury' => $jury])
            ->assertCreated()->assertJsonPath('data.jury.0.role.libelle', 'Président')->json('data.id');
        $this->postJson("/api/v1/projets/{$this->projet->id}/soutenance", ['date' => now()->addWeeks(2)->toIso8601String(), 'lieu' => 'Amphi B', 'jury' => $jury])->assertStatus(409);
        $this->postJson("/api/v1/soutenances/{$id}/annuler", ['motif' => 'Jury indisponible.'])->assertOk()->assertJsonPath('data.statut.code', 'ANNULEE');

        $nouvelle = $this->postJson("/api/v1/projets/{$this->projet->id}/soutenance", ['date' => now()->addWeeks(2)->toIso8601String(), 'lieu' => 'Amphi B', 'jury' => $jury])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/soutenances/{$nouvelle}/resultat", ['resultat' => 'Admis, mention bien.', 'note' => 15.5])->assertOk()->assertJsonPath('data.note', 15.5);
        $this->assertSame(StatutProjet::Soutenu, $this->projet->fresh()?->statut);

        $this->changer($this->amadou);
        $this->getJson('/api/v1/soutenances')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.resultat', 'Admis, mention bien.');
    }

    public function test_documents_depot_lecture_et_protection(): void
    {
        Storage::fake('local');
        $this->connecter($this->amadou);
        $this->post("/api/v1/projets/{$this->projet->id}/documents", ['type' => 'RAPPORT', 'fichier' => UploadedFile::fake()->createWithContent('virus.exe', "MZ\x90\x00binaire")])
            ->assertStatus(422)->assertJsonValidationErrors('fichier');
        $id = $this->post("/api/v1/projets/{$this->projet->id}/documents", ['type' => 'RAPPORT', 'fichier' => UploadedFile::fake()->createWithContent('rapport.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")])
            ->assertCreated()->assertJsonPath('data.type.libelle', 'Rapport')->assertJsonMissingPath('data.chemin')->json('data.id');

        $this->get("/api/v1/documents/{$id}/telechargement")->assertOk();

        $intrus = $this->etudiant('Intrus', Classe::firstOrFail());
        $this->changer($intrus);
        $this->get("/api/v1/documents/{$id}/telechargement")->assertForbidden();
        $this->getJson("/api/v1/projets/{$this->projet->id}/documents")->assertForbidden();

        $this->changer($this->encadrant);
        $this->getJson('/api/v1/rapports?statut=a_lire')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson("/api/v1/documents/{$id}/avis", ['critique' => 'Structure claire, conclusion à étoffer.'])->assertOk()->assertJsonPath('data.avis.0.enseignant', 'Awa Traoré');
        $this->getJson('/api/v1/rapports?statut=a_lire')->assertOk()->assertJsonPath('meta.total', 0);

        $this->changer($this->amadou);
        $this->deleteJson("/api/v1/documents/{$id}")->assertStatus(409);
    }

    public function test_passation_publication_et_signalement(): void
    {
        $this->connecter($this->amadou);
        $this->putJson("/api/v1/projets/{$this->projet->id}/passation", ['etat_prototype' => 'FONCTIONNEL'])->assertStatus(409);
        app(EtatProjet::class)->changer($this->projet, StatutProjet::Realisation, $this->encadrant);

        $this->changer($this->fatimata);
        $this->putJson("/api/v1/projets/{$this->projet->id}/passation", ['etat_prototype' => 'FONCTIONNEL'])->assertForbidden();
        $this->changer($this->amadou);
        $this->putJson("/api/v1/projets/{$this->projet->id}/passation", ['etat_prototype' => 'FONCTIONNEL', 'difficultes' => 'Alimentation solaire instable.', 'pistes_amelioration' => 'Ajouter une batterie tampon.'])->assertOk();
        $this->postJson("/api/v1/projets/{$this->projet->id}/publication")->assertStatus(409);

        $this->changer($this->encadrant);
        $this->postJson("/api/v1/projets/{$this->projet->id}/passation/confirmation", ['etat_prototype' => 'PARTIEL', 'commentaire' => 'Capteur de pluie à recalibrer.'])->assertOk();
        $this->getJson("/api/v1/projets/{$this->projet->id}/passation")->assertOk()->assertJsonPath('data.etat_confirme.libelle', 'Partiellement fonctionnel');
        $this->postJson("/api/v1/projets/{$this->projet->id}/publication")->assertStatus(409);
        app(EtatProjet::class)->changer($this->projet, StatutProjet::Soutenu, $this->chef);
        $this->postJson("/api/v1/projets/{$this->projet->id}/publication")->assertOk();
        $this->assertSame(StatutProjet::Cloture, $this->projet->fresh()?->statut);

        $this->changer($this->fatimata);
        $this->getJson('/api/v1/projets/anterieurs')->assertOk()->assertJsonPath('data.0.titre', 'Station météo connectée');
        $this->postJson("/api/v1/projets/{$this->projet->id}/signalements", ['description' => 'Le schéma électrique publié est incomplet.'])->assertCreated();

        $this->changer($this->chef);
        $signalement = $this->getJson('/api/v1/signalements')->assertOk()->assertJsonPath('data.0.auteur', 'Fatimata Ouedraogo')->json('data.0.id');
        $this->postJson("/api/v1/signalements/{$signalement}/traitement", ['reponse' => 'Schéma complété.'])->assertOk();
        $this->postJson("/api/v1/signalements/{$signalement}/traitement", ['reponse' => 'Encore.'])->assertStatus(409);

        /** @var list<array{etat: string}> $historique */
        $historique = $this->getJson("/api/v1/projets/{$this->projet->id}")->assertOk()->json('data.historique');
        $etats = array_column($historique, 'etat');
        foreach (['En réalisation', 'Soutenu', 'Clôturé'] as $etat) {
            $this->assertContains($etat, $etats);
        }
    }

    public function test_permissions_du_projet_et_liste_des_enseignants(): void
    {
        $this->connecter($this->amadou);
        $this->getJson("/api/v1/projets/{$this->projet->id}")->assertOk()->assertJsonPath('data.permissions.piloter', true)->assertJsonPath('data.permissions.diriger', false);
        $this->getJson('/api/v1/references/enseignants')->assertForbidden();

        $this->changer($this->chef);
        $this->getJson("/api/v1/projets/{$this->projet->id}")->assertOk()->assertJsonPath('data.permissions.diriger', true)->assertJsonPath('data.permissions.piloter', false);
        $this->getJson('/api/v1/references/enseignants')->assertOk()->assertJsonCount(2, 'data');
    }
}
