<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Departement;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Projet;
use App\Models\ProjetArchive;
use App\Models\RepresentantEntreprise;
use App\Models\Sujet;
use App\Models\Utilisateur;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjetsArchivesTest extends TestCase
{
    private Departement $gi;

    private Departement $ge;

    private Filiere $filiereGi;

    private Filiere $filiereGe;

    private Utilisateur $chef;

    private Utilisateur $enseignant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $this->ge = Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']);
        $this->filiereGi = Filiere::create(['departement_id' => $this->gi->id, 'nom' => 'Génie Logiciel']);
        $this->filiereGe = Filiere::create(['departement_id' => $this->ge->id, 'nom' => 'Électrotechnique']);
        $this->chef = $this->enseignant('Issouf', 'Kaboré', $this->gi);
        ChefDepartement::create(['departement_id' => $this->gi->id, 'enseignant_id' => $this->chef->id, 'date_debut' => now()]);
        $this->enseignant = $this->enseignant('Salif', 'Ouattara', $this->gi);
    }

    private function enseignant(string $prenom, string $nom, Departement $d): Utilisateur
    {
        $u = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['prenom' => $prenom, 'nom' => $nom]);
        Enseignant::create(['utilisateur_id' => $u->id, 'departement_id' => $d->id]);

        return $u;
    }

    private function etudiant(Departement $d): Utilisateur
    {
        $u = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $u->id, 'ine' => 'N'.fake()->unique()->numerify('###########'), 'departement_id' => $d->id]);

        return $u;
    }

    private function changer(Utilisateur $u): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($u);
    }

    /**
     * @param  array<string, mixed>  $surcharges
     * @return array<string, mixed>
     */
    private function fiche(array $surcharges = []): array
    {
        return [
            'departement_id' => $this->gi->id, 'filiere_id' => $this->filiereGi->id, 'annee' => '2022-2023', 'titre' => 'Station météo connectée', 'type_projet' => 'PFA',
            'resume' => 'Mesure de la température et de l’humidité, envoi par LoRa.', 'mots_cles' => ['météo', 'IoT'],
            'etudiants' => ['Awa Ouédraogo', 'Issa Zongo'], 'encadrants' => ['Salif Ouattara'], 'encadrants_comptes' => [$this->enseignant->id],
            ...$surcharges,
        ];
    }

    public function test_cycle_de_vie_droits_et_visibilite_de_toute_l_ecole(): void
    {
        $this->connecter($this->chef);
        $this->postJson('/api/v1/projets-archives', ['titre' => 'X'])->assertStatus(422)->assertJsonValidationErrors(['departement_id', 'filiere_id', 'annee', 'resume', 'titre']);
        $this->postJson('/api/v1/projets-archives', $this->fiche(['departement_id' => $this->ge->id, 'filiere_id' => $this->filiereGe->id]))->assertForbidden();
        // Département → Filière : une filière d'un autre département est refusée.
        $this->postJson('/api/v1/projets-archives', $this->fiche(['filiere_id' => $this->filiereGe->id]))->assertStatus(422)->assertJsonValidationErrors('filiere_id');
        $this->postJson('/api/v1/projets-archives', $this->fiche(['annee' => '2023']))->assertStatus(422)->assertJsonValidationErrors('annee');

        $id = $this->postJson('/api/v1/projets-archives', $this->fiche())->assertCreated()
            ->assertJsonPath('data.publie', false)->assertJsonPath('data.etudiants.1', 'Issa Zongo')
            ->assertJsonPath('data.encadrants_comptes.0.nom_complet', 'Salif Ouattara')
            ->assertJsonPath('data.completude.rubriques_manquantes', ['etat_prototype', 'difficultes', 'pistes_amelioration', 'ressources'])
            ->json('data.id');
        // Même titre (sans accents), même année, même département : doublon refusé.
        $this->postJson('/api/v1/projets-archives', $this->fiche(['titre' => 'STATION METEO connectee']))->assertStatus(409);
        $this->getJson('/api/v1/projets-archives?statut=a_completer')->assertOk()->assertJsonPath('meta.total', 1);

        // Brouillon : invisible pour un étudiant.
        $etudiantGi = $this->etudiant($this->gi);
        $etudiantGe = $this->etudiant($this->ge);
        $this->changer($etudiantGi);
        $this->getJson("/api/v1/projets-archives/{$id}")->assertForbidden();
        $this->getJson('/api/v1/base-connaissances')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/projets-archives')->assertForbidden();

        // Publication : visible de toute l'école, y compris d'un autre département.
        $this->changer($this->chef);
        $this->putJson("/api/v1/projets-archives/{$id}", ['etat_prototype' => 'PARTIEL', 'difficultes' => 'Portée radio limitée.'])->assertOk()->assertJsonPath('data.etat_prototype.code', 'PARTIEL');
        $this->postJson("/api/v1/projets-archives/{$id}/publication", ['publie' => true])->assertOk()->assertJsonPath('data.publie', true);
        $this->changer($etudiantGe);
        $this->getJson("/api/v1/projets-archives/{$id}")->assertOk()->assertJsonPath('data.permissions.modifier', false);
        $this->getJson('/api/v1/base-connaissances')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nature', 'ARCHIVE')->assertJsonPath('data.0.departement.nom', 'Génie Informatique')
            ->assertJsonPath('filtres.mon_departement', $this->ge->id);
        $this->getJson('/api/v1/base-connaissances?departement_id='.$this->ge->id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/base-connaissances?q=meteo&annee=2022-2023&etat_prototype=PARTIEL')->assertOk()->assertJsonPath('meta.total', 1);
        $this->putJson("/api/v1/projets-archives/{$id}", ['titre' => 'Piratage'])->assertForbidden();

        // Une entreprise n'y a pas accès.
        $representant = Utilisateur::factory()->profil(TypeProfil::Entreprise)->create();
        RepresentantEntreprise::create(['utilisateur_id' => $representant->id, 'entreprise_id' => Entreprise::create(['raison_sociale' => 'AgriTech'])->id]);
        $this->changer($representant);
        $this->getJson('/api/v1/base-connaissances')->assertForbidden();
        $this->getJson("/api/v1/projets-archives/{$id}")->assertForbidden();

        // Corbeille puis restauration, chaque action au journal.
        $this->changer($this->chef);
        $this->deleteJson("/api/v1/projets-archives/{$id}")->assertNoContent();
        $this->getJson('/api/v1/projets-archives?statut=corbeille')->assertOk()->assertJsonPath('data.0.supprime', true);
        $this->postJson("/api/v1/projets-archives/{$id}/restaurer")->assertOk()->assertJsonPath('data.supprime', false);
        foreach (['CREATION_ARCHIVE', 'MODIFICATION_ARCHIVE', 'PUBLICATION_ARCHIVE', 'SUPPRESSION_ARCHIVE', 'RESTAURATION_ARCHIVE'] as $action) {
            $this->assertDatabaseHas('journal_audit', ['action' => $action]);
        }

        // Tableau de bord, projets similaires et export.
        $this->getJson('/api/v1/sujets/similaires?'.http_build_query(['titre' => 'Station meteo', 'mots_cles' => ['météo']]))->assertOk()
            ->assertJsonPath('data.projets.0.nature', 'ARCHIVE')->assertJsonPath('data.projets.0.titre', 'Station météo connectée');
        $this->postJson('/api/v1/exports', ['type' => 'projets_anterieurs', 'format' => 'csv'])->assertCreated()->assertJsonPath('data.lignes', 1);
        $this->changer(Utilisateur::factory()->profil(TypeProfil::Administrateur)->create());
        $this->getJson('/api/v1/admin/tableau-de-bord')->assertOk()->assertJsonPath('data.materiel.projets_documentes', 1);
    }

    public function test_ressources_par_le_chef_l_encadrant_rattache_et_lecture_par_les_etudiants(): void
    {
        $this->connecter($this->chef);
        $id = $this->postJson('/api/v1/projets-archives', $this->fiche())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/projets-archives/{$id}/publication", ['publie' => true])->assertOk();
        $this->postJson("/api/v1/projets-archives/{$id}/ressources", ['libelle' => 'Rapport final', 'fichier' => UploadedFile::fake()->create('rapport.pdf', 300, 'application/pdf')])->assertCreated();
        $this->postJson("/api/v1/projets-archives/{$id}/ressources", ['libelle' => 'Code source', 'url' => 'javascript:alert(1)'])->assertStatus(422);
        $this->postJson("/api/v1/projets-archives/{$id}/ressources", ['libelle' => 'Rien'])->assertStatus(422);

        // Encadrant rattaché : il complète ; un autre enseignant, non.
        $this->changer($this->enseignant);
        $lien = $this->postJson("/api/v1/projets-archives/{$id}/ressources", ['libelle' => 'Code source', 'url' => 'https://github.com/exemple/station'])->assertCreated()->json('data.id');
        $autre = $this->enseignant('Paul', 'Zongo', $this->gi);
        $this->changer($autre);
        $this->postJson("/api/v1/projets-archives/{$id}/ressources", ['libelle' => 'Intrus', 'url' => 'https://exemple.bf'])->assertForbidden();
        $this->deleteJson("/api/v1/ressources-projets/{$lien}")->assertForbidden();

        // Un étudiant lit et télécharge, sans pouvoir supprimer.
        $this->changer($this->etudiant($this->ge));
        $fiche = $this->getJson("/api/v1/projets-archives/{$id}")->assertOk()->assertJsonCount(2, 'data.ressources');
        $fichier = collect((array) $fiche->json('data.ressources'))->firstWhere('type', 'FICHIER');
        $this->get("/api/v1/ressources-projets/{$fichier['id']}/telechargement")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->deleteJson("/api/v1/ressources-projets/{$fichier['id']}")->assertForbidden();

        $this->changer($this->chef);
        $this->deleteJson("/api/v1/ressources-projets/{$fichier['id']}")->assertNoContent();
        $this->assertDatabaseHas('journal_audit', ['action' => 'SUPPRESSION_RESSOURCE']);
    }

    public function test_import_avec_apercu_erreurs_doublons_puis_creation_en_brouillon(): void
    {
        $this->connecter($this->chef);
        $this->get('/api/v1/projets-archives/modeles/xlsx')->assertOk();
        $this->get('/api/v1/projets-archives/modeles/json')->assertOk();
        $this->postJson('/api/v1/projets-archives', $this->fiche(['titre' => 'Irrigation automatique']))->assertCreated();

        $csv = implode("\n", [
            'reference;annee;departement;filiere;type;titre;resume;mots_cles;etat_prototype;etudiants;encadrants;liens',
            'PFA-23-01;2022-2023;GI;Génie Logiciel;PFA;Robot suiveur de ligne;Robot autonome suivant une ligne noire.;"robotique; arduino";fonctionnel;Awa O.;Salif Ouattara;Code | https://github.com/exemple/robot',
            'PFA-23-02;2022/2023;Génie Informatique;genie logiciel;PFE;Gestion de bibliothèque;Application de prêt de livres.;web;partiel;Issa Z.;;',
            ';2022-2023;GI;Génie Logiciel;PFA;;Sans titre.;;;;;',
            ';2022-2023;GI;Génie Logiciel;PFA;IRRIGATION automatique;Doublon d\'une fiche existante.;;;;;',
            ';2022-2023;Génie Électrique;Électrotechnique;PFA;Hors périmètre;Département d\'un autre chef.;;;;;',
            ';22-23;GI;Génie Logiciel;XYZ;Année fausse;Résumé.;;cassé;;;pas-une-url',
            ';2022-2023;GI;Réseaux;PFA;Filière inconnue;Filière absente du département.;;;;;',
        ]);
        $fichier = UploadedFile::fake()->createWithContent('projets.csv', $csv);
        $analyse = $this->post('/api/v1/projets-archives/imports', ['fichier' => $fichier], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.resume', ['total' => 7, 'valides' => 2, 'erreurs' => 4, 'doublons' => 1]);
        $lignes = collect((array) $analyse->json('data.lignes'));
        $this->assertSame('DOUBLON', $lignes->firstWhere('titre', 'IRRIGATION automatique')['statut']);
        $this->assertContains('vous ne gérez pas le département « Génie Électrique »', $lignes->firstWhere('titre', 'Hors périmètre')['erreurs']);
        $this->assertCount(4, $lignes->firstWhere('titre', 'Année fausse')['erreurs']);
        $this->assertContains('filière « Réseaux » inconnue dans le département « Génie Informatique »', $lignes->firstWhere('titre', 'Filière inconnue')['erreurs']);
        $this->assertArrayNotHasKey('donnees', $lignes->first());

        $jeton = (string) $analyse->json('data.id');
        $this->postJson("/api/v1/projets-archives/imports/{$jeton}/confirmer")->assertOk()->assertJsonPath('data.crees', 2);
        $this->postJson("/api/v1/projets-archives/imports/{$jeton}/confirmer")->assertNotFound();

        $robot = ProjetArchive::where('titre', 'Robot suiveur de ligne')->firstOrFail();
        $this->assertFalse($robot->publie);
        $this->assertSame($this->filiereGi->id, $robot->filiere_id);
        $this->assertSame(['robotique', 'arduino'], $robot->mots_cles);
        $this->assertSame('FONCTIONNEL', $robot->etat_prototype?->value);
        $this->assertSame([$this->enseignant->id], $robot->encadrantsComptes()->pluck('id')->all(), 'Encadrant reconnu sans ambiguïté');
        $this->assertDatabaseHas('ressources_projets', ['archive_id' => $robot->id, 'type' => 'LIEN', 'url' => 'https://github.com/exemple/robot']);
        $this->assertDatabaseHas('journal_audit', ['action' => 'IMPORT_ARCHIVES']);

        // Un étudiant ne peut pas importer.
        $this->changer($this->etudiant($this->gi));
        $this->post('/api/v1/projets-archives/imports', ['fichier' => UploadedFile::fake()->createWithContent('p.csv', $csv)], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_completer_un_projet_publie_d_epotracer(): void
    {
        $annee = AnneeAcademique::create(['libelle' => '2024-2025', 'date_debut' => '2024-10-01', 'date_fin' => '2025-07-31', 'statut' => StatutAnnee::Cloturee]);
        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $this->gi->id, 'nom' => 'Les Bâtisseurs', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        $sujet = Sujet::create(['departement_id' => $this->gi->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $this->enseignant->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE', 'titre' => 'Serre connectée']);
        Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $this->enseignant->id, 'role' => 'ENCADRANT']);
        $projet = Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $sujet->id, 'annee_id' => $annee->id, 'departement_id' => $this->gi->id,
            'titre' => 'Serre connectée', 'type_projet' => 'PFA', 'statut' => StatutProjet::Cloture, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);

        // Pas encore publié : rien à compléter.
        $this->connecter($this->enseignant);
        $this->postJson("/api/v1/projets/{$projet->id}/ressources", ['libelle' => 'Vidéo', 'url' => 'https://exemple.bf/video'])->assertForbidden();

        $projet->forceFill(['publie_base_connaissances' => true, 'publie_le' => now()])->save();
        $this->postJson("/api/v1/projets/{$projet->id}/ressources", ['libelle' => 'Vidéo', 'url' => 'https://exemple.bf/video'])->assertCreated();
        $this->putJson("/api/v1/projets/{$projet->id}/complement", ['difficultes' => 'Capteurs sensibles à l’humidité.', 'pistes' => 'Boîtier étanche.'])->assertOk();
        $this->getJson("/api/v1/projets/{$projet->id}/ressources")->assertOk()->assertJsonPath('data.peut_completer', true)
            ->assertJsonPath('data.pistes_complement', 'Boîtier étanche.')->assertJsonCount(1, 'data.ressources');

        // Un étudiant lit les compléments, sans pouvoir en ajouter.
        $this->changer($this->etudiant($this->ge));
        $this->getJson("/api/v1/projets/{$projet->id}/ressources")->assertOk()->assertJsonPath('data.peut_completer', false);
        $this->postJson("/api/v1/projets/{$projet->id}/ressources", ['libelle' => 'Intrus', 'url' => 'https://exemple.bf'])->assertForbidden();
        $this->getJson('/api/v1/base-connaissances')->assertOk()->assertJsonPath('data.0.nature', 'PROJET');
        $this->assertDatabaseHas('journal_audit', ['action' => 'COMPLEMENT_PROJET']);
    }
}
