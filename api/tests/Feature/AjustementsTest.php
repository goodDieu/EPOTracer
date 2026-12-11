<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutMembre;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Composant;
use App\Models\Departement;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\Rencontre;
use App\Models\RepresentantEntreprise;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Services\Fiches\HistoriqueSujet;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AjustementsTest extends TestCase
{
    private function changer(Utilisateur $utilisateur): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($utilisateur);
    }

    public function test_preferences_conservees_cote_serveur(): void
    {
        $u = Utilisateur::factory()->create();
        $this->connecter($u);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.preferences.theme', 'systeme');
        $this->putJson('/api/v1/me/preferences', ['theme' => 'violet'])->assertStatus(422);
        $this->putJson('/api/v1/me/preferences', ['langue' => 'en'])->assertStatus(422);
        $this->putJson('/api/v1/me/preferences', ['theme' => 'sombre', 'densite' => 'compacte', 'menu_replie' => true])->assertOk()->assertJsonPath('data.theme', 'sombre');
        $this->getJson('/api/v1/me/preferences')->assertOk()->assertJsonPath('data.densite', 'compacte')->assertJsonPath('data.langue', 'fr');
        $this->assertDatabaseHas('journal_audit', ['action' => 'MODIFICATION_PREFERENCES', 'utilisateur_id' => $u->id]);

        // Copie par courriel seulement si l'utilisateur l'a demandée.
        $alerte = new Alerte('Titre', 'Message', '/projets');
        $this->assertSame(['database'], $alerte->via($u->refresh()));
        $this->putJson('/api/v1/me/preferences', ['notifications_courriel' => true])->assertOk();
        $this->assertSame(['database', 'mail'], $alerte->via($u->refresh()));
        $this->assertStringContainsString('/projets', (string) $alerte->toMail($u)->actionUrl);
    }

    public function test_sessions_listees_et_fermees_sans_exposer_leur_identifiant(): void
    {
        $u = Utilisateur::factory()->create();
        $autre = Utilisateur::factory()->create();
        $this->connecter($u);
        foreach ([['ancienne', $u->id, 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 Safari/537.36'], ['telephone', $u->id, 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile'], ['etrangere', $autre->id, 'Firefox/130.0']] as [$id, $user, $agent]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user, 'ip_address' => '10.0.0.8', 'user_agent' => $agent, 'payload' => '', 'last_activity' => now()->subHour()->timestamp]);
        }
        $sessions = $this->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame(['Chrome sur Windows', 'Chrome sur Android'], array_column((array) $sessions, 'appareil'));
        $this->assertStringNotContainsString('ancienne', (string) json_encode($sessions));
        $this->deleteJson('/api/v1/me/sessions/'.hash('sha256', 'etrangere'))->assertNotFound();
        $this->deleteJson('/api/v1/me/sessions/'.hash('sha256', 'ancienne'))->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'ancienne']);
        $this->deleteJson('/api/v1/me/sessions')->assertOk()->assertJsonPath('message', '1 autre(s) session(s) fermée(s).');
        $this->assertDatabaseHas('sessions', ['id' => 'etrangere']);
        $this->assertDatabaseHas('journal_audit', ['action' => 'REVOCATION_SESSION', 'utilisateur_id' => $u->id]);
    }

    public function test_creation_d_equipe_possible_apres_une_annee_cloturee(): void
    {
        $gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $ancienne = AnneeAcademique::create(['libelle' => '2024-2025', 'date_debut' => '2024-10-01', 'date_fin' => '2025-07-31', 'statut' => StatutAnnee::Cloturee]);
        $etudiant = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $etudiant->id, 'ine' => 'N01234567890', 'departement_id' => $gi->id, 'classe_id' => Classe::create(['departement_id' => $gi->id, 'nom' => 'CI1 GI'])->id]);
        $equipe = Equipe::create(['annee_id' => $ancienne->id, 'departement_id' => $gi->id, 'nom' => 'Les Anciens', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $etudiant->id, 'annee_id' => $ancienne->id, 'statut' => StatutMembre::Acceptee, 'role' => 'CHEF']);
        $this->connecter($etudiant);
        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonPath('meta.creation.possible', false)->assertJsonPath('meta.creation.raison', fn (string $r): bool => str_contains($r, 'Aucune année'));

        AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonPath('meta.creation.possible', true)->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/equipes', ['nom' => 'Les Nouveaux', 'type_projet' => 'PFE'])->assertCreated();
        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonPath('meta.creation.possible', false)->assertJsonPath('meta.creation.annee', '2025-2026');
    }

    public function test_bibliographie_facultative_et_documents_de_l_entreprise(): void
    {
        Storage::fake('local');
        $annee = AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $entreprise = Entreprise::create(['raison_sociale' => 'SolarTech']);
        $representant = Utilisateur::factory()->profil(TypeProfil::Entreprise)->create();
        RepresentantEntreprise::create(['utilisateur_id' => $representant->id, 'entreprise_id' => $entreprise->id]);
        $concurrent = Utilisateur::factory()->profil(TypeProfil::Entreprise)->create();
        RepresentantEntreprise::create(['utilisateur_id' => $concurrent->id, 'entreprise_id' => Entreprise::create(['raison_sociale' => 'Autre'])->id]);

        // Sujet d'entreprise complet sans bibliographie : la fiche se soumet.
        $sujet = Sujet::create(['departement_id' => $gi->id, 'origine' => 'ENTREPRISE', 'entreprise_id' => $entreprise->id, 'proposant_id' => $representant->id, 'type_projet' => 'PFA', 'statut' => 'BROUILLON',
            'titre' => 'Supervision de mini-réseaux', 'description' => 'Superviser des mini-réseaux solaires.', 'objectif_general' => 'Superviser.', 'niveau_etude' => 'CYCLE_INGENIEUR_1',
            'objectifs_specifiques' => ['Mesurer.', 'Alerter.'], 'taches' => ['Concevoir.', 'Tester.'], 'mots_cles' => ['Solaire', 'IoT'], 'bibliographies' => []]);
        $this->connecter($representant);
        $this->postJson("/api/v1/sujets/{$sujet->id}/soumettre")->assertOk();

        // Le sujet est attribué : l'entreprise partage un document avec l'équipe.
        $classe = Classe::create(['departement_id' => $gi->id, 'nom' => 'CI1 GI']);
        $etudiant = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $etudiant->id, 'ine' => 'N01234567891', 'departement_id' => $gi->id, 'classe_id' => $classe->id]);
        $encadrant = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();
        Enseignant::create(['utilisateur_id' => $encadrant->id, 'departement_id' => $gi->id]);
        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $gi->id, 'classe_id' => $classe->id, 'nom' => 'Réseau', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $etudiant->id, 'annee_id' => $annee->id, 'statut' => StatutMembre::Acceptee, 'role' => 'CHEF']);
        Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $encadrant->id, 'role' => 'ENCADRANT']);
        $projet = Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $sujet->id, 'annee_id' => $annee->id, 'departement_id' => $gi->id,
            'titre' => $sujet->titre, 'type_projet' => 'PFA', 'statut' => StatutProjet::Realisation, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);
        $pdf = fn (): UploadedFile => UploadedFile::fake()->createWithContent('specifications.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $this->changer($concurrent);
        $this->post("/api/v1/projets/{$projet->id}/ressources-entreprise", ['fichier' => $pdf()])->assertForbidden();
        $this->changer($representant);
        $this->post("/api/v1/projets/{$projet->id}/ressources-entreprise", ['fichier' => UploadedFile::fake()->createWithContent('outil.exe', 'MZ binaire')])->assertStatus(422);
        $id = $this->post("/api/v1/projets/{$projet->id}/ressources-entreprise", ['fichier' => $pdf()])->assertCreated()
            ->assertJsonPath('data.type.libelle', 'Document de l\'entreprise')->json('data.id');
        $this->getJson("/api/v1/projets/{$projet->id}/documents")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/entreprise/projets-parraines')->assertOk()->assertJsonPath('data.0.relation', 'Sujet proposé par votre entreprise')->assertJsonPath('data.0.mes_documents', 1);

        $this->changer($etudiant);
        $this->getJson("/api/v1/projets/{$projet->id}/documents")->assertOk()->assertJsonPath('data.0.nom', 'specifications.pdf');
        $this->get("/api/v1/documents/{$id}/telechargement")->assertOk();
        $this->post("/api/v1/projets/{$projet->id}/documents", ['type' => 'RESSOURCE_ENTREPRISE', 'fichier' => $pdf()])->assertStatus(422);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.0.titre', 'Document de l\'entreprise');

        $this->changer($representant);
        $this->deleteJson("/api/v1/documents/{$id}")->assertNoContent();
        $this->assertTrue(class_exists(HistoriqueSujet::class));
    }

    public function test_parite_v1_chef_de_departement_profil_et_base_de_connaissances(): void
    {
        $gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $ge = Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']);
        $chef = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();
        Enseignant::create(['utilisateur_id' => $chef->id, 'departement_id' => $gi->id]);
        ChefDepartement::create(['departement_id' => $gi->id, 'enseignant_id' => $chef->id, 'date_debut' => now()]);
        $filiereGe = Filiere::create(['departement_id' => $ge->id, 'nom' => 'Électrotechnique']);

        $this->connecter($chef);
        $filiere = $this->postJson('/api/v1/departement/filieres', ['nom' => 'Génie logiciel', 'departement_id' => $ge->id])->assertCreated()
            ->assertJsonPath('data.departement.nom', 'Génie Informatique')->json('data.id');
        $this->postJson('/api/v1/departement/classes', ['nom' => 'CI2 GL', 'filiere_id' => $filiereGe->id])->assertStatus(422);
        $this->postJson('/api/v1/departement/classes', ['nom' => 'CI2 GL', 'filiere_id' => $filiere])->assertCreated();
        $this->patchJson("/api/v1/departement/filieres/{$filiereGe->id}", ['nom' => 'Piratage'])->assertForbidden();
        $this->putJson('/api/v1/departement/regles', ['regles' => [['type_projet' => 'PFA', 'taille_equipe_max' => 4]]])->assertOk();
        $this->getJson('/api/v1/departement/classes')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/departements')->assertForbidden();
        $this->patchJson('/api/v1/me', ['telephone' => '+226 70 00 00 00', 'prenom' => 'Issouf'])->assertOk()->assertJsonPath('data.telephone', '+226 70 00 00 00');
        $this->patchJson('/api/v1/me', ['telephone' => '<script>'])->assertStatus(422);

        // Base de connaissances : un projet publié se consulte dans son département seulement.
        $annee = AnneeAcademique::create(['libelle' => '2024-2025', 'date_debut' => '2024-10-01', 'date_fin' => '2025-07-31', 'statut' => StatutAnnee::Cloturee]);
        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $gi->id, 'nom' => 'Les Éclaireurs', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        $sujet = Sujet::create(['departement_id' => $gi->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $chef->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE', 'titre' => 'Station météo', 'mots_cles' => ['Météo', 'IoT']]);
        $projet = Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $sujet->id, 'annee_id' => $annee->id, 'departement_id' => $gi->id,
            'titre' => 'Station météo', 'type_projet' => 'PFA', 'statut' => StatutProjet::Cloture, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);
        $projet->forceFill(['publie_base_connaissances' => true])->save();
        $lecteur = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $lecteur->id, 'ine' => 'N09999999999', 'departement_id' => $gi->id]);
        $etranger = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $etranger->id, 'ine' => 'N08888888888', 'departement_id' => $ge->id]);
        $this->changer($lecteur);
        $this->getJson("/api/v1/projets/{$projet->id}")->assertOk()->assertJsonPath('data.permissions.piloter', false);
        $this->getJson("/api/v1/projets/{$projet->id}/documents")->assertOk();
        // Base de connaissances commune : un étudiant d'un autre département lit aussi le projet publié.
        $this->changer($etranger);
        $this->getJson("/api/v1/projets/{$projet->id}")->assertOk()->assertJsonPath('data.permissions.piloter', false);
        // Une entreprise sans lien avec le projet, non.
        $representant = Utilisateur::factory()->profil(TypeProfil::Entreprise)->create();
        RepresentantEntreprise::create(['utilisateur_id' => $representant->id, 'entreprise_id' => Entreprise::create(['raison_sociale' => 'Sans lien'])->id]);
        $this->changer($representant);
        $this->getJson("/api/v1/projets/{$projet->id}")->assertForbidden();
    }

    public function test_parite_v1_materiel_similaire_etiquette_et_brouillon_de_compte_rendu(): void
    {
        config()->set('securite.demo_password', self::MOT_DE_PASSE);
        $this->seed(DemoSeeder::class);
        $aicha = Utilisateur::where('email', 'aicha.sawadogo@etu.epo.bf')->firstOrFail();
        $projet = Projet::where('titre', 'like', 'Système intelligent%')->firstOrFail();
        $this->connecter($aicha);
        $this->getJson("/api/v1/projets/{$projet->id}/materiel-similaire")->assertOk();

        $labo = Utilisateur::where('email', 'labo@epotracer.local')->firstOrFail();
        $this->changer($labo);
        $composant = Composant::query()->firstOrFail();
        $this->getJson('/api/v1/stock/composants/identifiant/'.$composant->identifiant)->assertOk()->assertJsonPath('data.id', $composant->id);
        $this->getJson('/api/v1/stock/composants/identifiant/INCONNU-1')->assertNotFound();

        // Brouillon de compte rendu abandonné par l'équipe.
        $rencontre = Rencontre::where('statut', 'TERMINEE')->firstOrFail();
        $this->changer($aicha);
        $this->deleteJson("/api/v1/rencontres/{$rencontre->id}/compte-rendu")->assertStatus(409);
    }
}
