<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutMembre;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Jobs\GenererExport;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Document;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\Export;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\RepresentantEntreprise;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Services\Rapports\GenerateurExport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EntreprisesRapportsTest extends TestCase
{
    private Departement $gi;

    private Utilisateur $chef;

    private Utilisateur $encadrant;

    private Utilisateur $amadou;

    private Utilisateur $representant;

    private Utilisateur $concurrent;

    private Entreprise $entreprise;

    private Projet $projet;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $annee = AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $classe = Classe::create(['departement_id' => $this->gi->id, 'nom' => 'CI1 GI']);
        $this->chef = $this->enseignant('Issouf');
        ChefDepartement::create(['departement_id' => $this->gi->id, 'enseignant_id' => $this->chef->id, 'date_debut' => now()]);
        $this->encadrant = $this->enseignant('Awa');
        $this->entreprise = Entreprise::create(['raison_sociale' => 'SolarTech Burkina']);
        $this->representant = $this->representant($this->entreprise, 'Mamadou');
        $this->concurrent = $this->representant(Entreprise::create(['raison_sociale' => 'Faso Énergie']), 'Clarisse');
        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $this->gi->id, 'classe_id' => $classe->id, 'nom' => 'Solaire Connect', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        $this->amadou = Utilisateur::factory()->create(['prenom' => 'Amadou']);
        Etudiant::create(['utilisateur_id' => $this->amadou->id, 'ine' => 'N01234567890', 'departement_id' => $this->gi->id, 'classe_id' => $classe->id]);
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $this->amadou->id, 'annee_id' => $annee->id, 'statut' => StatutMembre::Acceptee, 'role' => 'CHEF']);
        $sujet = Sujet::create(['departement_id' => $this->gi->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $this->encadrant->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE', 'titre' => 'Optimisation photovoltaïque', 'mots_cles' => ['Solaire']]);
        Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $this->encadrant->id, 'role' => 'ENCADRANT']);
        $this->projet = Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $sujet->id, 'annee_id' => $annee->id, 'departement_id' => $this->gi->id,
            'titre' => 'Optimisation photovoltaïque', 'type_projet' => 'PFA', 'statut' => StatutProjet::Realisation, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);
    }

    private function enseignant(string $prenom): Utilisateur
    {
        $u = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['prenom' => $prenom]);
        Enseignant::create(['utilisateur_id' => $u->id, 'departement_id' => $this->gi->id]);

        return $u;
    }

    private function representant(Entreprise $entreprise, string $prenom): Utilisateur
    {
        $u = Utilisateur::factory()->profil(TypeProfil::Entreprise)->create(['prenom' => $prenom]);
        RepresentantEntreprise::create(['utilisateur_id' => $u->id, 'entreprise_id' => $entreprise->id, 'poste' => 'Directeur technique']);

        return $u;
    }

    private function changer(Utilisateur $utilisateur): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($utilisateur);
    }

    private function document(string $nom): Document
    {
        Storage::disk('local')->put('projets/'.$nom, '%PDF-1.4');

        return Document::create(['projet_id' => $this->projet->id, 'depose_par_id' => $this->amadou->id, 'type' => 'RAPPORT', 'nom' => $nom, 'chemin' => 'projets/'.$nom, 'format_mime' => 'application/pdf', 'taille_octets' => 8]);
    }

    public function test_cahier_des_charges_d_un_sujet_d_entreprise(): void
    {
        $sujet = Sujet::create(['departement_id' => $this->gi->id, 'origine' => 'ENTREPRISE', 'entreprise_id' => $this->entreprise->id, 'proposant_id' => $this->representant->id, 'type_projet' => 'PFE', 'statut' => 'BROUILLON', 'titre' => 'Supervision de mini-réseaux']);
        $pdf = UploadedFile::fake()->createWithContent('cdc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->connecter($this->concurrent);
        $this->post("/api/v1/sujets/{$sujet->id}/cahier-des-charges", ['fichier' => $pdf])->assertForbidden();
        $this->changer($this->representant);
        $this->post("/api/v1/sujets/{$sujet->id}/cahier-des-charges", ['fichier' => UploadedFile::fake()->createWithContent('x.exe', 'MZ binaire')])->assertStatus(422);
        $this->post("/api/v1/sujets/{$sujet->id}/cahier-des-charges", ['fichier' => $pdf])->assertOk();
        $this->get("/api/v1/sujets/{$sujet->id}/cahier-des-charges")->assertOk();
    }

    public function test_parrainage_acces_aux_livrables_et_evaluation(): void
    {
        $partage = $this->document('rapport-final.pdf');
        $prive = $this->document('notes-internes.pdf');

        $this->connecter($this->representant);
        $this->getJson('/api/v1/entreprise/projets-disponibles')->assertOk()->assertJsonPath('data.0.titre', 'Optimisation photovoltaïque');
        $demande = $this->postJson("/api/v1/projets/{$this->projet->id}/parrainage", ['message' => 'Nous fournissons les panneaux.'])->assertCreated();
        $this->postJson("/api/v1/projets/{$this->projet->id}/parrainage")->assertStatus(409);
        $this->getJson('/api/v1/entreprise/projets-disponibles')->assertJsonPath('data.0.demande_en_attente', true);
        $this->getJson("/api/v1/projets/{$this->projet->id}/documents")->assertForbidden();

        $this->changer($this->concurrent);
        $this->postJson("/api/v1/projets/{$this->projet->id}/parrainage")->assertCreated();

        $this->changer($this->chef);
        $demandes = collect((array) $this->getJson('/api/v1/demandes-parrainage?statut=EN_ATTENTE')->assertOk()->assertJsonCount(2, 'data')->json('data'));
        $miennes = $demandes->firstWhere('entreprise', 'SolarTech Burkina');
        $this->assertIsArray($miennes);
        $this->postJson("/api/v1/demandes-parrainage/{$miennes['id']}/decision", ['decision' => 'REFUSEE'])->assertStatus(422);
        $this->postJson("/api/v1/demandes-parrainage/{$miennes['id']}/decision", ['decision' => 'ACCEPTEE'])->assertOk();
        $this->assertSame($this->entreprise->id, $this->projet->fresh()?->entreprise_parrain_id);
        $this->getJson('/api/v1/demandes-parrainage?statut=REFUSEE')->assertJsonPath('data.0.entreprise', 'Faso Énergie');

        $this->changer($this->representant);
        $this->getJson("/api/v1/projets/{$this->projet->id}/documents")->assertOk()->assertJsonCount(0, 'data');
        $this->get("/api/v1/documents/{$partage->id}/telechargement")->assertForbidden();
        $this->getJson("/api/v1/projets/{$this->projet->id}/budget")->assertForbidden();

        $this->changer($this->encadrant);
        $this->putJson("/api/v1/documents/{$partage->id}/acces-entreprise")->assertForbidden();
        $this->changer($this->chef);
        $this->putJson("/api/v1/documents/{$partage->id}/acces-entreprise")->assertOk();

        $this->changer($this->representant);
        $this->getJson("/api/v1/projets/{$this->projet->id}/documents")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nom', 'rapport-final.pdf');
        $this->get("/api/v1/documents/{$partage->id}/telechargement")->assertOk();
        $this->get("/api/v1/documents/{$prive->id}/telechargement")->assertForbidden();
        $this->getJson('/api/v1/entreprise/documents')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/entreprise/projets-parraines')->assertOk()->assertJsonPath('data.0.livrables', 1)->assertJsonPath('data.0.evaluable', false);

        // Grille (administration) puis évaluation après la soutenance.
        $this->changer(Utilisateur::factory()->profil(TypeProfil::Administrateur)->create());
        $this->postJson('/api/v1/grilles-evaluation', ['intitule' => 'Grille PFA', 'criteres' => [['intitule' => 'Prototype', 'bareme' => 20, 'poids' => 60], ['intitule' => 'Rapport', 'bareme' => 10, 'poids' => 30]]])->assertStatus(422);
        $grille = $this->postJson('/api/v1/grilles-evaluation', ['intitule' => 'Grille PFA', 'criteres' => [['intitule' => 'Prototype', 'bareme' => 20, 'poids' => 60], ['intitule' => 'Rapport', 'bareme' => 10, 'poids' => 40]]])
            ->assertCreated()->json('data.id');

        $this->changer($this->representant);
        $criteres = collect((array) $this->getJson('/api/v1/grilles-evaluation')->assertOk()->json('data.0.criteres'))->pluck('id')->all();
        $notes = [['critere_id' => $criteres[0], 'note' => 16], ['critere_id' => $criteres[1], 'note' => 7.5, 'commentaire' => 'Bien structuré.']];
        $this->putJson("/api/v1/projets/{$this->projet->id}/evaluation", ['grille_id' => $grille, 'notes' => $notes, 'publier' => true])->assertStatus(409);
        $this->projet->forceFill(['statut' => StatutProjet::Soutenu])->save();
        $this->putJson("/api/v1/projets/{$this->projet->id}/evaluation", ['grille_id' => $grille, 'notes' => [['critere_id' => $criteres[1], 'note' => 12]], 'publier' => false])->assertStatus(422);
        $this->putJson("/api/v1/projets/{$this->projet->id}/evaluation", ['grille_id' => $grille, 'notes' => [$notes[0]], 'publier' => true])->assertStatus(422);
        $this->putJson("/api/v1/projets/{$this->projet->id}/evaluation", ['grille_id' => $grille, 'notes' => [$notes[0]], 'publier' => false])->assertOk()->assertJsonPath('data.note_globale', null);
        $this->changer($this->amadou);
        $this->getJson("/api/v1/projets/{$this->projet->id}/evaluations")->assertOk()->assertJsonCount(0, 'data');
        $this->changer($this->representant);
        // (16/20 × 60 + 7,5/10 × 40) / 100 × 20 = 15,6
        $this->putJson("/api/v1/projets/{$this->projet->id}/evaluation", ['grille_id' => $grille, 'notes' => $notes, 'commentaire' => 'Équipe sérieuse.', 'publier' => true])
            ->assertOk()->assertJsonPath('data.note_globale', 15.6);
        $this->putJson("/api/v1/projets/{$this->projet->id}/evaluation", ['grille_id' => $grille, 'notes' => $notes, 'publier' => true])->assertStatus(409);
        $this->changer($this->amadou);
        $this->getJson("/api/v1/projets/{$this->projet->id}/evaluations")->assertOk()->assertJsonPath('data.0.note_globale', 15.6)->assertJsonPath('data.0.notes.1.commentaire', 'Bien structuré.');
        $this->changer(Utilisateur::factory()->profil(TypeProfil::Administrateur)->create());
        $this->putJson("/api/v1/grilles-evaluation/{$grille}", ['intitule' => 'Grille PFA', 'criteres' => [['intitule' => 'Tout', 'bareme' => 20, 'poids' => 100]]])->assertStatus(409);
    }

    public function test_rapports_selon_le_profil_et_formats(): void
    {
        $this->connecter($this->amadou);
        $types = collect((array) $this->getJson('/api/v1/rapports/types')->assertOk()->json('data'))->pluck('code')->all();
        $this->assertContains('projets', $types);
        $this->assertNotContains('comptes', $types);
        $this->postJson('/api/v1/exports', ['type' => 'comptes', 'format' => 'xlsx'])->assertForbidden();
        $id = $this->postJson('/api/v1/exports', ['type' => 'projets', 'format' => 'xlsx'])->assertCreated()->assertJsonPath('data.statut.code', 'PRET')->assertJsonPath('data.lignes', 1)->json('data.id');
        $this->get("/api/v1/exports/{$id}/telechargement")->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->changer($this->chef);
        $this->postJson('/api/v1/exports', ['type' => 'equipes', 'format' => 'csv'])->assertCreated()->assertJsonPath('data.lignes', 1);
        $pdf = $this->postJson('/api/v1/exports', ['type' => 'projets', 'format' => 'pdf'])->assertCreated()->json('data.id');
        $this->get("/api/v1/exports/{$pdf}/telechargement")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/v1/exports/{$id}/telechargement")->assertForbidden();
        $this->getJson('/api/v1/exports')->assertOk()->assertJsonCount(2, 'data');

        // Gros volume : file d'attente puis notification.
        config()->set('securite.seuil_export_file', 0);
        Queue::fake([GenererExport::class]);
        $this->changer(Utilisateur::factory()->profil(TypeProfil::Administrateur)->create());
        $file = $this->postJson('/api/v1/exports', ['type' => 'comptes', 'format' => 'xlsx'])->assertStatus(202)->assertJsonPath('data.statut.code', 'EN_ATTENTE')->json('data.id');
        Queue::assertPushed(GenererExport::class);
        (new GenererExport((string) $file))->handle(app(GenerateurExport::class));
        $this->assertSame('PRET', Export::query()->findOrFail((string) $file)->statut->value);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.0.titre', 'Export prêt');
    }
}
