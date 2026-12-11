<?php

namespace Tests\Feature\Admin;

use App\Enums\StatutCompte;
use App\Enums\StatutImport;
use App\Enums\TypeProfil;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\ImportEtudiants;
use App\Models\Institut;
use App\Models\Utilisateur;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ListeOfficielleTest extends TestCase
{
    /** @param array<string, mixed> $donnees */
    private function fichierJson(array $donnees, string $nom = 'liste.json'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, (string) json_encode($donnees, JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, mixed> */
    private function exemple(): array
    {
        return ['institut' => ['nom' => 'Institut Supérieur d\'Informatique', 'departements' => [[
            'nom' => 'Génie Logiciel',
            'filieres' => [['nom' => 'Développement logiciel', 'classes' => [['nom' => 'L3 GL', 'etudiants' => [
                ['INE' => 'N01234520231', 'email' => 'amadou.ouedraogo@exemple.bf'],
                ['INE' => 'N06789020232', 'email' => 'Fatimata.Kabore@exemple.bf'],
                ['INE' => 'N06789020232', 'email' => 'autre@exemple.bf'],
                ['INE' => '??', 'email' => 'x@exemple.bf'],
                ['INE' => 'N09999999999', 'email' => 'pas-un-email'],
            ]]]]],
        ]]]];
    }

    public function test_import_json_en_deux_temps(): void
    {
        $this->connecterAdmin();

        $analyse = $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => $this->fichierJson($this->exemple())])
            ->assertCreated()
            ->assertJsonPath('data.format', 'json')
            ->assertJsonPath('data.resume.total', 5)
            ->assertJsonPath('data.resume.nouveaux', 2)
            ->assertJsonPath('data.resume.doublons', 1)
            ->assertJsonPath('data.resume.invalides', 2)
            ->assertJsonPath('data.resume.departements_a_creer', ['Génie Logiciel'])
            ->assertJsonPath('data.lignes.1.email', 'fatimata.kabore@exemple.bf');

        // Rien n'est enregistré avant la confirmation.
        $this->assertDatabaseCount('etudiants_autorises', 0);
        $this->assertDatabaseCount('departements', 0);

        $this->postJson('/api/v1/admin/etudiants-autorises/imports/'.$analyse->json('data.id').'/confirmer')
            ->assertOk()
            ->assertJsonPath('data.ajoutes', 2)
            ->assertJsonPath('data.departements_crees', 1)
            ->assertJsonPath('data.filieres_creees', 1)
            ->assertJsonPath('data.classes_creees', 1);

        $this->assertDatabaseCount('etudiants_autorises', 2);
        $departement = Departement::where('nom', 'Génie Logiciel')->firstOrFail();
        $this->assertSame('GL', $departement->code);
        $ligne = EtudiantAutorise::with('classe.filiere')->where('ine', 'N01234520231')->firstOrFail();
        $this->assertSame('Développement logiciel', $ligne->classe?->filiere->nom);
        $this->assertSame($ligne->classe->filiere_id, $ligne->filiere_id);
        $this->assertNotNull($departement->institut_id);
        $this->assertDatabaseHas('journal_audit', ['action' => 'IMPORT_LISTE_ETUDIANTS']);

        // Une deuxième confirmation est refusée ; un nouvel import identique ne crée rien.
        $this->postJson('/api/v1/admin/etudiants-autorises/imports/'.$analyse->json('data.id').'/confirmer')->assertStatus(409);
        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => $this->fichierJson($this->exemple())])
            ->assertCreated()
            ->assertJsonPath('data.resume.nouveaux', 0)
            ->assertJsonPath('data.resume.deja_presents', 2)
            ->assertJsonPath('data.resume.departements_a_creer', []);
    }

    public function test_import_csv_point_virgule_avec_bom_et_conflits(): void
    {
        $this->connecterAdmin();
        $departement = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);
        EtudiantAutorise::create(['ine' => 'N01234520231', 'email' => 'deja@exemple.bf', 'departement_id' => $departement->id]);

        $csv = "\u{FEFF}Institut;Département;Filière;Classe;INE;E-mail\n"
            ."ISI;genie logiciel;Développement;L3 GL;N01234520231;amadou@exemple.bf\n"
            ."ISI;Génie Logiciel;Développement;L3 GL;n05555555555;awa@exemple.bf\n";

        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', $csv)])
            ->assertCreated()
            ->assertJsonPath('data.format', 'csv')
            ->assertJsonPath('data.resume.conflits', 1)
            ->assertJsonPath('data.resume.nouveaux', 1)
            ->assertJsonPath('data.resume.departements_a_creer', [])
            ->assertJsonPath('data.lignes.1.ine', 'N05555555555')
            ->assertJsonPath('data.lignes.0.ligne', 2);
    }

    public function test_un_departement_ou_institut_est_reconnu_par_son_code(): void
    {
        $this->connecterAdmin();
        $institut = Institut::create(['nom' => 'Institut du Génie Informatique et Télécommunications', 'code' => 'IGIT']);
        Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI', 'institut_id' => $institut->id]);

        $csv = "institut;departement;filiere;classe;INE;email\nIGIT;gi;Génie Logiciel;CI1 GI;N01111111111;a@exemple.bf\n";

        $id = $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', $csv)])
            ->assertCreated()
            ->assertJsonPath('data.resume.instituts_a_creer', [])
            ->assertJsonPath('data.resume.departements_a_creer', [])
            ->json('data.id');

        $this->postJson("/api/v1/admin/etudiants-autorises/imports/{$id}/confirmer")->assertOk()->assertJsonPath('data.departements_crees', 0);
        $this->assertDatabaseCount('instituts', 1);
    }

    public function test_import_excel(): void
    {
        $this->connecterAdmin();
        $chemin = tempnam(sys_get_temp_dir(), 'liste').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($chemin);
        $writer->addRow(Row::fromValues(['institut', 'departement', 'filiere', 'classe', 'INE', 'email']));
        $writer->addRow(Row::fromValues(['ISI', 'Électronique', 'Électronique embarquée', 'L2 EL', 'N07777777777', 'paul@exemple.bf']));
        $writer->close();

        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => new UploadedFile($chemin, 'liste.xlsx', null, null, true)])
            ->assertCreated()
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.resume.nouveaux', 1)
            ->assertJsonPath('data.resume.classes_a_creer.0.classe', 'L2 EL')
            ->assertJsonPath('data.resume.filieres_a_creer.0.filiere', 'Électronique embarquée');
    }

    public function test_classe_sans_filiere_resolue_si_unique_sinon_erreur_claire(): void
    {
        $this->connecterAdmin();
        $gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $this->classe($gi, 'CI1', 'Génie Logiciel');
        $this->classe($gi, 'CI1', 'Intelligence Artificielle');
        $this->classe($gi, 'CI2 GL', 'Génie Logiciel');

        // Ancien format sans colonne filière : classe unique retrouvée, classe ambiguë ou inconnue signalée.
        $csv = "institut;departement;classe;INE;email\n"
            ."ISI;GI;CI2 GL;N01111111111;a@exemple.bf\n"
            ."ISI;GI;CI1;N02222222222;b@exemple.bf\n"
            ."ISI;GI;CI9;N03333333333;c@exemple.bf\n";
        $reponse = $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.resume.nouveaux', 1)->assertJsonPath('data.resume.invalides', 2)
            ->assertJsonPath('data.lignes.0.filiere', 'Génie Logiciel');
        $this->assertStringContainsString('ambiguë', (string) json_encode($reponse->json('data.lignes.1'), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('Filière manquante', (string) json_encode($reponse->json('data.lignes.2'), JSON_UNESCAPED_UNICODE));

        // Même nom de classe dans deux filières : la filière précisée lève l'ambiguïté.
        $csv = "institut;departement;filiere;classe;INE;email\nISI;GI;Intelligence Artificielle;CI1;N02222222222;b@exemple.bf\n";
        $id = $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.resume.nouveaux', 1)->assertJsonPath('data.resume.classes_a_creer', [])->json('data.id');
        $this->postJson("/api/v1/admin/etudiants-autorises/imports/{$id}/confirmer")->assertOk()->assertJsonPath('data.classes_creees', 0);
        $ligne = EtudiantAutorise::with('classe.filiere')->where('ine', 'N02222222222')->firstOrFail();
        $this->assertSame('Intelligence Artificielle', $ligne->classe?->filiere->nom);
    }

    public function test_fichiers_refuses_avec_un_message_clair(): void
    {
        $this->connecterAdmin();

        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.pdf', 'x')])
            ->assertStatus(422)->assertJsonPath('code', 'FICHIER_INVALIDE');
        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.json', '{pas du json')])
            ->assertStatus(422)->assertJsonPath('code', 'FICHIER_INVALIDE');
        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', "nom;prenom\nA;B\n")])
            ->assertStatus(422)->assertJsonPath('code', 'FICHIER_INVALIDE');
        $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => $this->fichierJson(['institut' => ['nom' => 'ISI', 'departements' => []]])])
            ->assertStatus(422)->assertJsonPath('message', 'Le fichier ne contient aucun étudiant.');
        $this->postJson('/api/v1/admin/etudiants-autorises/imports', [])->assertStatus(422)->assertJsonValidationErrors('fichier');
    }

    public function test_un_import_appartient_a_son_auteur_et_peut_etre_annule(): void
    {
        $this->connecterAdmin();
        $id = $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => $this->fichierJson($this->exemple())])->json('data.id');
        $this->deleteJson("/api/v1/admin/etudiants-autorises/imports/{$id}")->assertNoContent();
        $this->postJson("/api/v1/admin/etudiants-autorises/imports/{$id}/confirmer")->assertStatus(409);

        $autreAdmin = Utilisateur::factory()->profil(TypeProfil::Administrateur)->create();
        $importAutre = ImportEtudiants::create([
            'utilisateur_id' => $autreAdmin->id, 'nom_fichier' => 'x.json', 'format' => 'json',
            'statut' => StatutImport::Analyse, 'lignes' => [], 'resume' => [],
        ]);
        $this->postJson("/api/v1/admin/etudiants-autorises/imports/{$importAutre->id}/confirmer")->assertNotFound();
        $this->deleteJson("/api/v1/admin/etudiants-autorises/imports/{$importAutre->id}")->assertNotFound();
    }

    public function test_l_import_active_les_etudiants_en_attente(): void
    {
        Notification::fake();
        $this->connecterAdmin();
        $compte = Utilisateur::factory()->statut(StatutCompte::EnAttenteActivation)->create(['email' => 'amadou.ouedraogo@exemple.bf']);
        Etudiant::create(['utilisateur_id' => $compte->id, 'ine' => 'N01234520231']);

        $id = $this->post('/api/v1/admin/etudiants-autorises/imports', ['fichier' => $this->fichierJson($this->exemple())])->json('data.id');
        $this->postJson("/api/v1/admin/etudiants-autorises/imports/{$id}/confirmer")
            ->assertOk()->assertJsonPath('data.comptes_actives', 1);

        $this->assertSame(StatutCompte::Actif, $compte->fresh()?->statut);
        $etudiant = Etudiant::find($compte->id);
        $this->assertNotNull($etudiant?->classe_id);
        $this->assertDatabaseHas('etudiants_autorises', ['ine' => 'N01234520231', 'utilisateur_id' => $compte->id]);
    }

    public function test_saisie_manuelle_recherche_et_filtres(): void
    {
        $this->connecterAdmin();
        $departement = Departement::create(['nom' => 'Génie Logiciel', 'code' => 'GL']);

        $id = $this->postJson('/api/v1/admin/etudiants-autorises', ['ine' => ' n01234520231 ', 'email' => 'A@Exemple.bf', 'departement_id' => $departement->id])
            ->assertCreated()->assertJsonPath('data.ine', 'N01234520231')->assertJsonPath('data.inscrit', false)->json('data.id');
        $this->postJson('/api/v1/admin/etudiants-autorises', ['ine' => 'N01234520231', 'email' => 'b@exemple.bf', 'departement_id' => $departement->id])
            ->assertStatus(422)->assertJsonValidationErrors('ine');

        $this->getJson('/api/v1/admin/etudiants-autorises?q=exemple')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('statistiques.inscrits', 0);
        $this->getJson('/api/v1/admin/etudiants-autorises?statut=inscrit')->assertOk()->assertJsonPath('meta.total', 0);

        $this->patchJson("/api/v1/admin/etudiants-autorises/{$id}", ['email' => 'c@exemple.bf'])->assertOk()->assertJsonPath('data.email', 'c@exemple.bf');
        $this->deleteJson("/api/v1/admin/etudiants-autorises/{$id}")->assertNoContent();
    }

    public function test_les_modeles_sont_telechargeables(): void
    {
        $this->connecterAdmin();

        $json = $this->get('/api/v1/admin/etudiants-autorises/modeles/json')->assertOk();
        $this->assertStringContainsString('"INE": "N01234520231"', (string) $json->streamedContent());

        $csv = $this->get('/api/v1/admin/etudiants-autorises/modeles/csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('institut;departement;filiere;classe;INE;email', (string) $csv->streamedContent());

        $this->get('/api/v1/admin/etudiants-autorises/modeles/xlsx')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get('/api/v1/admin/etudiants-autorises/modeles/pdf')->assertNotFound();
    }
}
