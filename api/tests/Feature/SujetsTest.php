<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutMembre;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class SujetsTest extends TestCase
{
    private Departement $gi;

    private Classe $classe;

    private Utilisateur $chef;

    private Utilisateur $enseignant;

    protected function setUp(): void
    {
        parent::setUp();
        AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $this->classe = Classe::create(['departement_id' => $this->gi->id, 'nom' => 'CI1 GI']);
        $this->chef = $this->enseignant('Issouf', 'Kaboré');
        ChefDepartement::create(['departement_id' => $this->gi->id, 'enseignant_id' => $this->chef->id, 'date_debut' => now()]);
        $this->enseignant = $this->enseignant('Awa', 'Traoré');
    }

    private function enseignant(string $prenom, string $nom, ?Departement $departement = null): Utilisateur
    {
        $u = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create(['prenom' => $prenom, 'nom' => $nom]);
        Enseignant::create(['utilisateur_id' => $u->id, 'departement_id' => ($departement ?? $this->gi)->id]);

        return $u;
    }

    /** Équipe active dont le premier étudiant est chef. */
    private function equipe(string $nom, string ...$prenoms): Equipe
    {
        $equipe = Equipe::create(['annee_id' => AnneeAcademique::ouverte()?->id, 'departement_id' => $this->gi->id, 'classe_id' => $this->classe->id, 'nom' => $nom, 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        foreach ($prenoms as $i => $prenom) {
            $u = Utilisateur::factory()->create(['prenom' => $prenom, 'nom' => 'Ouedraogo']);
            Etudiant::create(['utilisateur_id' => $u->id, 'ine' => 'N'.fake()->unique()->numerify('###########'), 'departement_id' => $this->gi->id, 'classe_id' => $this->classe->id]);
            MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $u->id, 'annee_id' => $equipe->annee_id, 'statut' => StatutMembre::Acceptee, 'role' => $i === 0 ? 'CHEF' : 'MEMBRE']);
        }

        return $equipe;
    }

    private function chefDe(Equipe $equipe): Utilisateur
    {
        return Utilisateur::findOrFail($equipe->chef()->firstOrFail()->etudiant_id);
    }

    /**
     * @param  array<string, mixed>  $surcharges
     * @return array<string, mixed>
     */
    private function ficheComplete(array $surcharges = []): array
    {
        return [
            'titre' => 'Optimisation du rendement photovoltaïque',
            'type_projet' => 'PFA',
            'description' => 'Concevoir un système intelligent qui optimise le rendement d\'une installation photovoltaïque.',
            'objectif_general' => 'Optimiser automatiquement le rendement énergétique d\'un panneau.',
            'objectifs_specifiques' => ['Étudier les systèmes photovoltaïques.', 'Collecter les données électriques.'],
            'taches' => ['Recherche bibliographique.', 'Développement logiciel.'],
            'mots_cles' => ['Photovoltaïque', 'Intelligence artificielle'],
            'niveau_etude' => 'CYCLE_INGENIEUR_1',
            'competences' => 'Programmation, systèmes embarqués',
            'bibliographies' => ['Messenger, R. Photovoltaic Systems Engineering, CRC Press, 2010.', 'Site web : IEA – https://www.iea.org'],
            ...$surcharges,
        ];
    }

    private function sujetDisponible(): Sujet
    {
        $this->connecter($this->enseignant);
        $id = $this->postJson('/api/v1/sujets', $this->ficheComplete())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/sujets/{$id}/soumettre")->assertOk();
        $this->changer($this->chef);
        $this->postJson("/api/v1/sujets/{$id}/evaluation")->assertOk();
        $this->postJson("/api/v1/sujets/{$id}/decision", ['decision' => 'ACCEPTEE'])->assertOk()->assertJsonPath('data.statut.code', 'DISPONIBLE');

        return Sujet::query()->whereKey($id)->firstOrFail();
    }

    private function changer(Utilisateur $utilisateur): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($utilisateur);
    }

    public function test_un_brouillon_se_sauvegarde_incomplet_mais_ne_se_soumet_pas_incomplet(): void
    {
        $this->connecter($this->enseignant);
        $id = $this->postJson('/api/v1/sujets', ['titre' => 'Robot suiveur de ligne'])->assertCreated()
            ->assertJsonPath('data.statut.code', 'BROUILLON')
            ->assertJsonPath('data.origine.libelle', 'Enseignant · Awa Traoré')
            ->assertJsonPath('data.fiche.auteurs', ['Awa Traoré'])
            ->json('data.id');

        // Sauvegarde automatique : rubriques partielles acceptées, éléments vides ignorés.
        $this->patchJson("/api/v1/sujets/{$id}", ['objectifs_specifiques' => ['Étudier les capteurs.', '  ']])->assertOk()
            ->assertJsonPath('data.fiche.objectifs_specifiques', ['Étudier les capteurs.']);

        $this->postJson("/api/v1/sujets/{$id}/soumettre")->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION')
            ->assertJsonPath('errors.objectifs_specifiques.0', 'Ajoutez au moins deux objectifs spécifiques.')
            ->assertJsonStructure(['errors' => ['description', 'objectif_general', 'taches', 'mots_cles', 'bibliographies', 'niveau_etude']]);

        // L'historique n'est jamais vide.
        $this->getJson("/api/v1/sujets/{$id}/historique")->assertOk()->assertJsonPath('data.0.titre', 'Création : brouillon');

        // Un brouillon n'est visible que de son auteur.
        $this->changer($this->chef);
        $this->getJson("/api/v1/sujets/{$id}")->assertForbidden();
    }

    public function test_parcours_complet_soumission_evaluation_catalogue_choix(): void
    {
        $this->connecter($this->enseignant);
        $id = $this->postJson('/api/v1/sujets', $this->ficheComplete())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/sujets/{$id}/soumettre")->assertOk()
            ->assertJsonPath('data.statut.code', 'SOUMIS')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.encadrants.0.nom_complet', 'Awa Traoré');

        $this->changer($this->chef);
        $this->getJson('/api/v1/sujets?portee=evaluation')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson("/api/v1/sujets/{$id}/decision", ['decision' => 'ACCEPTEE'])->assertStatus(409);
        $this->postJson("/api/v1/sujets/{$id}/evaluation")->assertOk()->assertJsonPath('data.statut.code', 'EN_EVALUATION');

        $collegue = $this->enseignant('Paul', 'Zongo');
        $this->changer($collegue);
        $this->postJson("/api/v1/sujets/{$id}/avis", ['sens' => 'FAVORABLE', 'commentaire' => 'Pertinent et réaliste.'])->assertOk();

        $this->changer($this->chef);
        $this->getJson("/api/v1/sujets/{$id}")->assertOk()->assertJsonPath('data.avis.0.enseignant', 'Paul Zongo');
        $this->postJson("/api/v1/sujets/{$id}/decision", ['decision' => 'ACCEPTEE'])->assertOk()->assertJsonPath('data.statut.code', 'DISPONIBLE');

        $equipe = $this->equipe('Les Bâtisseurs', 'Amadou', 'Fatimata');
        $this->changer($this->chefDe($equipe));
        $this->getJson('/api/v1/sujets?portee=catalogue')->assertOk()->assertJsonPath('data.0.permissions.choisir', true);
        $this->postJson("/api/v1/sujets/{$id}/choisir")->assertOk()->assertJsonPath('message', 'Sujet attribué à votre équipe. Bon projet !');

        $projet = Projet::where('equipe_id', $equipe->id)->firstOrFail();
        $this->assertSame(StatutProjet::Affecte, $projet->statut);
        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonPath('data.0.sujet.titre', 'Optimisation du rendement photovoltaïque')
            ->assertJsonPath('data.0.encadrants.0.nom_complet', 'Awa Traoré');

        // Attribution exclusive : une autre équipe ne peut plus le choisir.
        $autre = $this->equipe('Solaire Connect', 'Aïcha');
        $this->changer($this->chefDe($autre));
        $this->postJson("/api/v1/sujets/{$id}/choisir")->assertStatus(409)->assertJsonPath('message', 'Ce sujet n\'est plus disponible.');

        // L'encadrante retrouve l'équipe dans ses projets encadrés.
        $this->changer($this->enseignant);
        $this->getJson('/api/v1/projets')->assertOk()->assertJsonPath('data.0.equipe.nom', 'Les Bâtisseurs');

        /** @var list<array{titre: string}> $evenements */
        $evenements = $this->getJson("/api/v1/sujets/{$id}/historique")->assertOk()->json('data');
        $historique = array_column($evenements, 'titre');
        $this->assertContains('Disponible → Attribué', $historique);
        $this->assertContains('Version 1 de la fiche', $historique);
    }

    public function test_un_simple_membre_ne_choisit_pas_et_la_composition_est_figee(): void
    {
        $sujet = $this->sujetDisponible();
        $equipe = $this->equipe('Les Bâtisseurs', 'Amadou', 'Fatimata');
        $membre = Utilisateur::findOrFail(MembreEquipe::where('equipe_id', $equipe->id)->where('role', 'MEMBRE')->firstOrFail()->etudiant_id);
        $this->changer($membre);
        $this->postJson("/api/v1/sujets/{$sujet->id}/choisir")->assertStatus(409);

        $this->changer($this->chefDe($equipe));
        $this->postJson("/api/v1/sujets/{$sujet->id}/choisir")->assertOk();
        $this->postJson("/api/v1/equipes/{$equipe->id}/quitter")->assertStatus(409);
    }

    public function test_refus_avec_motif_puis_nouvelle_soumission(): void
    {
        $this->connecter($this->enseignant);
        $id = $this->postJson('/api/v1/sujets', $this->ficheComplete())->json('data.id');
        $this->postJson("/api/v1/sujets/{$id}/soumettre");
        $this->changer($this->chef);
        $this->postJson("/api/v1/sujets/{$id}/evaluation");
        $this->postJson("/api/v1/sujets/{$id}/decision", ['decision' => 'REFUSEE'])->assertStatus(422)->assertJsonValidationErrors('motif');
        $this->postJson("/api/v1/sujets/{$id}/decision", ['decision' => 'REFUSEE', 'motif' => 'Sujet trop proche d\'un projet de l\'an dernier.'])
            ->assertOk()->assertJsonPath('data.statut.code', 'REFUSE')->assertJsonPath('data.motif_refus', 'Sujet trop proche d\'un projet de l\'an dernier.');

        $this->changer($this->enseignant);
        $this->patchJson("/api/v1/sujets/{$id}", ['titre' => 'Optimisation photovoltaïque par apprentissage'])->assertOk()->assertJsonPath('data.version', 2);
        $this->postJson("/api/v1/sujets/{$id}/soumettre")->assertOk()->assertJsonPath('data.statut.code', 'SOUMIS')->assertJsonPath('data.version', 3);

        /** @var list<array{titre: string, differences: list<array{champ: string, avant: string}>}> $evenements */
        $evenements = $this->getJson("/api/v1/sujets/{$id}/historique")->json('data');
        $differences = array_values(array_filter($evenements, fn (array $e): bool => $e['titre'] === 'Version 2 de la fiche'))[0]['differences'];
        $this->assertSame('Titre du projet', $differences[0]['champ']);
        $this->assertSame('Optimisation du rendement photovoltaïque', $differences[0]['avant']);
    }

    public function test_une_idee_d_etudiants_acceptee_revient_a_son_equipe(): void
    {
        $equipe = $this->equipe('Les Bâtisseurs', 'Amadou', 'Fatimata');
        $this->connecter($this->chefDe($equipe));
        $id = $this->postJson('/api/v1/sujets', $this->ficheComplete(['titre' => 'Application de covoiturage étudiant']))->assertCreated()
            ->assertJsonPath('data.origine.libelle', 'Équipe · Les Bâtisseurs')
            ->assertJsonPath('data.fiche.auteurs', ['Amadou Ouedraogo', 'Fatimata Ouedraogo'])
            ->json('data.id');
        $this->postJson("/api/v1/sujets/{$id}/soumettre")->assertOk();
        $this->getJson('/api/v1/sujets?portee=miens')->assertOk()->assertJsonPath('meta.total', 1);

        $this->changer($this->chef);
        $this->postJson("/api/v1/sujets/{$id}/evaluation");
        $this->postJson("/api/v1/sujets/{$id}/decision", ['decision' => 'ACCEPTEE'])->assertOk()->assertJsonPath('data.statut.code', 'ATTRIBUE');
        $this->assertSame('INITIATEURS', Projet::where('equipe_id', $equipe->id)->firstOrFail()->mode_affectation->value);
    }

    public function test_encadrement_volontaire_et_designation_par_le_chef(): void
    {
        $sujet = $this->sujetDisponible();
        $paul = $this->enseignant('Paul', 'Zongo');
        $this->changer($paul);
        $this->postJson("/api/v1/sujets/{$sujet->id}/encadrement", ['role' => 'ENCADRANT'])->assertStatus(409);
        $this->postJson("/api/v1/sujets/{$sujet->id}/encadrement", ['role' => 'CO_ENCADRANT'])->assertOk()->assertJsonPath('data.encadrants.1.nom_complet', 'Paul Zongo');
        $this->getJson('/api/v1/sujets?portee=miens')->assertOk()->assertJsonPath('meta.total', 1);
        $this->deleteJson("/api/v1/sujets/{$sujet->id}/encadrement")->assertOk()->assertJsonCount(1, 'data.encadrants');

        $ailleurs = $this->enseignant('Rose', 'Somé', Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']));
        $this->changer($ailleurs);
        $this->getJson("/api/v1/sujets/{$sujet->id}")->assertForbidden();
        $this->postJson("/api/v1/sujets/{$sujet->id}/encadrement", ['role' => 'CO_ENCADRANT'])->assertForbidden();

        $this->changer($this->chef);
        $this->putJson("/api/v1/sujets/{$sujet->id}/encadrants", ['enseignant_id' => $paul->id, 'role' => 'ENCADRANT'])->assertOk()
            ->assertJsonPath('data.encadrants.0.nom_complet', 'Paul Zongo');
        $this->putJson("/api/v1/sujets/{$sujet->id}/encadrants", ['enseignant_id' => $ailleurs->id, 'role' => 'CO_ENCADRANT'])->assertStatus(422);
    }

    public function test_affectation_exceptionnelle_par_le_chef(): void
    {
        $sujet = $this->sujetDisponible();
        $equipe = $this->equipe('Vision IA', 'Mariam');
        $this->changer($this->enseignant);
        $this->postJson("/api/v1/sujets/{$sujet->id}/affectation-exceptionnelle", ['equipe_id' => $equipe->id, 'motif' => 'Équipe arrivée en retard.'])->assertForbidden();
        $this->changer($this->chef);
        $this->postJson("/api/v1/sujets/{$sujet->id}/affectation-exceptionnelle", ['equipe_id' => $equipe->id, 'motif' => 'court'])->assertStatus(422);
        $this->postJson("/api/v1/sujets/{$sujet->id}/affectation-exceptionnelle", ['equipe_id' => $equipe->id, 'motif' => 'Équipe constituée après la date de choix.'])->assertOk();
        $this->assertSame('EXCEPTION', Projet::where('equipe_id', $equipe->id)->firstOrFail()->mode_affectation->value);
    }

    public function test_les_etudiants_ne_voient_que_le_catalogue(): void
    {
        $this->connecter($this->enseignant);
        $id = $this->postJson('/api/v1/sujets', $this->ficheComplete())->json('data.id');
        $this->postJson("/api/v1/sujets/{$id}/soumettre");
        $equipe = $this->equipe('Les Bâtisseurs', 'Amadou');
        $this->changer($this->chefDe($equipe));
        $this->getJson("/api/v1/sujets/{$id}")->assertForbidden();
        $this->getJson('/api/v1/sujets?portee=catalogue')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/sujets?portee=evaluation')->assertForbidden();
    }

    public function test_export_pdf_et_word_fideles_au_modele(): void
    {
        $sujet = $this->sujetDisponible();
        $this->changer($this->enseignant);

        $pdf = $this->get("/api/v1/sujets/{$sujet->id}/export/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $docx = $this->get("/api/v1/sujets/{$sujet->id}/export/docx")->assertOk();
        $reponse = $docx->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $reponse);
        $chemin = $reponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($chemin));
        $document = (string) $zip->getFromName('word/document.xml');
        foreach (['PROJET DE FIN D’ANNÉE (PFA)', 'Titre du projet', 'Objectifs spécifiques', 'Tâches à réaliser', 'Photovoltaïque ; Intelligence artificielle', 'Première année – Cycle Ingénieur', '[1] Messenger'] as $attendu) {
            $this->assertStringContainsString(htmlspecialchars($attendu, ENT_XML1), $document);
        }
        $this->get("/api/v1/sujets/{$sujet->id}/export/odt")->assertNotFound();
    }

    public function test_un_sujet_attribue_ne_peut_plus_etre_retire(): void
    {
        $sujet = $this->sujetDisponible();
        $equipe = $this->equipe('Les Bâtisseurs', 'Amadou');
        $this->changer($this->chefDe($equipe));
        $this->postJson("/api/v1/sujets/{$sujet->id}/choisir")->assertOk();
        $this->changer($this->enseignant);
        $this->deleteJson("/api/v1/sujets/{$sujet->id}")->assertStatus(409);

        $brouillon = $this->postJson('/api/v1/sujets', ['titre' => 'Brouillon à jeter'])->json('data.id');
        $this->deleteJson("/api/v1/sujets/{$brouillon}")->assertNoContent();
        $this->assertDatabaseMissing('sujets', ['id' => $brouillon]);
    }

    public function test_projets_anterieurs_et_reprise(): void
    {
        $sujet = $this->sujetDisponible();
        $ancienne = $this->equipe('Anciens', 'Lamine');
        $projet = Projet::create(['equipe_id' => $ancienne->id, 'sujet_id' => $sujet->id, 'annee_id' => $ancienne->annee_id, 'departement_id' => $this->gi->id,
            'titre' => 'Station météo connectée', 'type_projet' => 'PFA', 'statut' => StatutProjet::Cloture, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()->subYear()]);
        $projet->forceFill(['publie_base_connaissances' => true, 'publie_le' => now()])->save();

        $equipe = $this->equipe('Repreneurs', 'Salif');
        $this->changer($this->chefDe($equipe));
        $this->getJson('/api/v1/projets/anterieurs')->assertOk()->assertJsonPath('data.0.titre', 'Station météo connectée');
        $this->postJson('/api/v1/sujets', ['titre' => 'Station météo v2', 'projet_source_id' => $projet->id])->assertCreated()
            ->assertJsonPath('data.projet_source.titre', 'Station météo connectée');
    }
}
