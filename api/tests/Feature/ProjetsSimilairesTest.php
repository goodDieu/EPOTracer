<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\Projet;
use App\Models\RepresentantEntreprise;
use App\Models\Sujet;
use App\Models\Utilisateur;
use Tests\TestCase;

class ProjetsSimilairesTest extends TestCase
{
    private Departement $gi;

    private Utilisateur $enseignant;

    private Sujet $meteo;

    protected function setUp(): void
    {
        parent::setUp();
        $annee = AnneeAcademique::create(['libelle' => '2024-2025', 'date_debut' => '2024-10-01', 'date_fin' => '2025-07-31', 'statut' => StatutAnnee::Cloturee]);
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $autre = Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']);
        $this->enseignant = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create();
        Enseignant::create(['utilisateur_id' => $this->enseignant->id, 'departement_id' => $this->gi->id]);

        $sujet = fn (Departement $d, string $titre, string $statut, array $mots = [], ?string $description = null): Sujet => Sujet::create([
            'departement_id' => $d->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $this->enseignant->id, 'type_projet' => 'PFA',
            'statut' => $statut, 'titre' => $titre, 'mots_cles' => $mots, 'description' => $description,
        ]);
        $this->meteo = $sujet($this->gi, 'Station météo connectée pour l’agriculture', 'DISPONIBLE', ['Météo', 'IoT'], 'Capteurs de température et d’humidité reliés en LoRa.');
        $sujet($this->gi, 'Gestion de la bibliothèque', 'DISPONIBLE', ['Livres']);
        $sujet($this->gi, 'Station météo brouillon', 'BROUILLON', ['Météo']);
        $sujet($this->gi, 'Station météo en évaluation', 'EN_EVALUATION', ['Météo']);
        $sujet($autre, 'Station météo du département voisin', 'DISPONIBLE', ['Météo']);

        // Projet publié l'an dernier, dans la base de connaissances.
        $ancien = $sujet($this->gi, 'Station météorologique solaire', 'ATTRIBUE', ['météo', 'solaire']);
        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $this->gi->id, 'nom' => 'Les Météorologues', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $ancien->id, 'annee_id' => $annee->id, 'departement_id' => $this->gi->id,
            'titre' => 'Station météorologique solaire', 'type_projet' => 'PFA', 'statut' => StatutProjet::Cloture, 'mode_affectation' => 'CHOIX_CATALOGUE',
            'date_affectation' => now()->subYear()])->forceFill(['publie_base_connaissances' => true, 'publie_le' => now()->subMonths(5)])->save();
    }

    public function test_suggestions_pendant_la_saisie_sans_accents_et_dans_le_departement(): void
    {
        $this->connecter($this->enseignant);

        $reponse = $this->getJson('/api/v1/sujets/similaires?'.http_build_query(['titre' => 'Station meteo connectee', 'mots_cles' => ['METEO']]))->assertOk();

        $sujets = collect((array) $reponse->json('data.sujets'));
        $this->assertSame('Station météo connectée pour l’agriculture', $sujets->first()['titre']);
        $this->assertContains('Mots clés communs : Météo', $sujets->first()['raisons']);
        $this->assertContains('Titre proche', $sujets->first()['raisons']);
        $titres = $sujets->pluck('titre')->all();
        $this->assertNotContains('Gestion de la bibliothèque', $titres);
        $this->assertNotContains('Station météo brouillon', $titres, 'Les brouillons restent privés');
        $this->assertNotContains('Station météo du département voisin', $titres, 'Autre département');

        $reponse->assertJsonPath('data.projets.0.titre', 'Station météorologique solaire')->assertJsonPath('data.projets.0.annee', '2024-2025');
        $this->assertContains('Station météo en évaluation', $titres, 'Visible par les enseignants du département');

        // Un étudiant ne voit que les sujets ouverts aux équipes, comme dans le catalogue.
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $etudiant = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $etudiant->id, 'ine' => 'N12345678901', 'departement_id' => $this->gi->id]);
        $this->connecter($etudiant);
        $titresEtudiant = collect((array) $this->getJson('/api/v1/sujets/similaires?'.http_build_query(['titre' => 'Station meteo', 'mots_cles' => ['Météo']]))->assertOk()->json('data.sujets'))->pluck('titre')->all();
        $this->assertContains('Station météo connectée pour l’agriculture', $titresEtudiant);
        $this->assertNotContains('Station météo en évaluation', $titresEtudiant);
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($this->enseignant);

        // Rien à proposer pour un texte trop court ou sans rapport.
        $this->getJson('/api/v1/sujets/similaires?titre=Sta')->assertOk()->assertJsonCount(0, 'data.sujets');
        $this->getJson('/api/v1/sujets/similaires?titre=Logiciel+de+comptabilite')->assertOk()->assertJsonCount(0, 'data.sujets')->assertJsonCount(0, 'data.projets');
    }

    public function test_projets_similaires_sur_la_fiche_d_un_sujet_et_portee_entreprise(): void
    {
        $this->connecter($this->enseignant);
        $titres = collect((array) $this->getJson("/api/v1/sujets/{$this->meteo->id}/similaires")->assertOk()->json('data.sujets'))->pluck('titre')->all();
        $this->assertNotContains($this->meteo->titre, $titres, 'Le sujet lui-même est exclu');
        $this->getJson("/api/v1/sujets/{$this->meteo->id}/similaires")->assertJsonPath('data.projets.0.titre', 'Station météorologique solaire');

        // Une entreprise voit les sujets ouverts de tous les départements, pas les projets des départements.
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $representant = Utilisateur::factory()->profil(TypeProfil::Entreprise)->create();
        RepresentantEntreprise::create(['utilisateur_id' => $representant->id, 'entreprise_id' => Entreprise::create(['raison_sociale' => 'AgriTech'])->id]);
        $this->connecter($representant);
        $reponse = $this->getJson('/api/v1/sujets/similaires?'.http_build_query(['titre' => 'Station météo', 'mots_cles' => ['Météo']]))->assertOk()->assertJsonCount(0, 'data.projets');
        $this->assertContains('Station météo du département voisin', collect((array) $reponse->json('data.sujets'))->pluck('titre')->all());
    }
}
