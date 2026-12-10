<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\StatutMembre;
use App\Enums\StatutProjet;
use App\Enums\TypeProfil;
use App\Models\Affectation;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Composant;
use App\Models\Departement;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Equipe;
use App\Models\Etudiant;
use App\Models\FichePassation;
use App\Models\Laboratoire;
use App\Models\Lot;
use App\Models\MembreEquipe;
use App\Models\ModeleComposant;
use App\Models\Projet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AchatsLaboratoireTest extends TestCase
{
    private Departement $gi;

    private Laboratoire $labo;

    private Utilisateur $responsable;

    private Utilisateur $csaf;

    private Utilisateur $chef;

    private Utilisateur $encadrant;

    private Utilisateur $amadou;

    private Utilisateur $fatimata;

    private Projet $projet;

    protected function setUp(): void
    {
        parent::setUp();
        $annee = AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI', 'duree_reservation_jours' => 10]);
        $classe = Classe::create(['departement_id' => $this->gi->id, 'nom' => 'CI1 GI']);
        $this->labo = Laboratoire::create(['nom' => 'Laboratoire d\'Électronique', 'code' => 'LEE']);
        $this->responsable = Utilisateur::factory()->profil(TypeProfil::ResponsableLaboratoire)->create(['prenom' => 'Moussa', 'nom' => 'Ilboudo']);
        $this->labo->responsables()->attach($this->responsable->id);
        $this->csaf = Utilisateur::factory()->profil(TypeProfil::Csaf)->create(['prenom' => 'Salif', 'nom' => 'Ouattara']);
        $this->chef = $this->enseignant('Issouf', 'Kaboré');
        ChefDepartement::create(['departement_id' => $this->gi->id, 'enseignant_id' => $this->chef->id, 'date_debut' => now()]);
        $this->encadrant = $this->enseignant('Awa', 'Traoré');
        $equipe = Equipe::create(['annee_id' => $annee->id, 'departement_id' => $this->gi->id, 'classe_id' => $classe->id, 'nom' => 'Solaire Connect', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        $this->amadou = $this->etudiant('Amadou', $classe);
        $this->fatimata = $this->etudiant('Fatimata', $classe);
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $this->amadou->id, 'annee_id' => $annee->id, 'statut' => StatutMembre::Acceptee, 'role' => 'CHEF']);
        MembreEquipe::create(['equipe_id' => $equipe->id, 'etudiant_id' => $this->fatimata->id, 'annee_id' => $annee->id, 'statut' => StatutMembre::Acceptee, 'role' => 'MEMBRE']);
        $sujet = Sujet::create(['departement_id' => $this->gi->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $this->encadrant->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE', 'titre' => 'Optimisation photovoltaïque']);
        Encadrement::create(['sujet_id' => $sujet->id, 'enseignant_id' => $this->encadrant->id, 'role' => 'ENCADRANT']);
        $this->projet = Projet::create(['equipe_id' => $equipe->id, 'sujet_id' => $sujet->id, 'annee_id' => $annee->id, 'departement_id' => $this->gi->id,
            'titre' => 'Optimisation photovoltaïque', 'type_projet' => 'PFA', 'statut' => StatutProjet::Affecte, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);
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

    private function statut(): StatutProjet
    {
        return Projet::query()->findOrFail($this->projet->id)->statut;
    }

    /**
     * @param  TestResponse<JsonResponse>  $reponse
     * @return Collection<int, array<string, mixed>>
     */
    private function tableau(TestResponse $reponse, string $chemin): Collection
    {
        /** @var list<array<string, mixed>> $donnees */
        $donnees = $reponse->json($chemin);

        return collect($donnees);
    }

    private function changer(Utilisateur $utilisateur): void
    {
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $this->connecter($utilisateur);
    }

    /** @return array{emplacement: string, arduino: string, resistance: string, capteur: string, composants: list<string>} */
    private function preparerStock(): array
    {
        $this->connecter($this->responsable);
        $emplacement = $this->postJson('/api/v1/stock/emplacements', ['laboratoire_id' => $this->labo->id, 'nom' => 'Armoire A', 'type' => 'STOCK_COURANT'])->assertCreated()->json('data.id');
        $categorie = $this->postJson('/api/v1/stock/categories', ['libelle' => 'Microcontrôleurs'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/stock/categories', ['libelle' => 'microcontrôleurs'])->assertStatus(422);
        $arduino = $this->postJson('/api/v1/stock/modeles', ['categorie_id' => $categorie, 'designation' => 'Arduino Uno R3', 'reference' => 'ARD-UNO-R3', 'mode_suivi' => 'UNITAIRE', 'prix_indicatif' => 9000])->assertCreated()->json('data.id');
        $resistance = $this->postJson('/api/v1/stock/modeles', ['categorie_id' => $categorie, 'designation' => 'Résistance 10 kΩ', 'mode_suivi' => 'PAR_LOT'])->assertCreated()->json('data.id');
        $capteur = $this->postJson('/api/v1/stock/modeles', ['categorie_id' => $categorie, 'designation' => 'Pyranomètre SP-110', 'mode_suivi' => 'UNITAIRE'])->assertCreated()->json('data.id');
        $composants = $this->postJson('/api/v1/stock/composants', ['modele_id' => $arduino, 'emplacement_id' => $emplacement, 'quantite' => 2])->assertCreated()->json('data.ids');
        $this->postJson('/api/v1/stock/lots', ['modele_id' => $arduino, 'emplacement_id' => $emplacement, 'quantite' => 5])->assertStatus(422);
        $this->postJson('/api/v1/stock/lots', ['modele_id' => $resistance, 'emplacement_id' => $emplacement, 'quantite' => 100])->assertCreated()->assertJsonPath('data.quantite_disponible', 100);

        return ['emplacement' => $emplacement, 'arduino' => $arduino, 'resistance' => $resistance, 'capteur' => $capteur, 'composants' => $composants];
    }

    public function test_parcours_complet_du_materiel_jusqu_a_la_restitution(): void
    {
        $stock = $this->preparerStock();
        $lot = Lot::firstOrFail();

        // Le chef de département rattache le projet au laboratoire.
        $this->changer($this->chef);
        $this->putJson("/api/v1/projets/{$this->projet->id}/laboratoire", ['laboratoire_id' => $this->labo->id])->assertOk();

        // Exploration du stock par l'équipe.
        $this->changer($this->fatimata);
        $this->getJson("/api/v1/projets/{$this->projet->id}/stock-disponible")->assertOk()->assertJsonCount(2, 'data.composants')->assertJsonPath('data.lots.0.quantite_disponible', 100);
        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['composant_id' => $stock['composants'][0], 'quantite' => 1])->assertCreated();
        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['composant_id' => $stock['composants'][0], 'quantite' => 1])->assertStatus(409);
        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['lot_id' => $lot->id, 'quantite' => 500])->assertStatus(409);
        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['lot_id' => $lot->id, 'quantite' => 20])->assertCreated();
        $this->assertSame(StatutProjet::ExplorationStock, $this->statut());
        $this->postJson("/api/v1/projets/{$this->projet->id}/fin-exploration")->assertForbidden();

        $this->changer($this->amadou);
        $this->postJson("/api/v1/projets/{$this->projet->id}/fin-exploration")->assertOk();

        // Liste d'achat : prix unitaire, total de ligne et total de liste.
        $liste = $this->postJson("/api/v1/projets/{$this->projet->id}/listes-achat", ['type' => 'PRINCIPALE'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/listes-achat/{$liste}/lignes", ['designation' => 'Pyranomètre', 'quantite_demandee' => 2])->assertStatus(422)->assertJsonValidationErrors('prix_unitaire');
        $this->postJson("/api/v1/listes-achat/{$liste}/lignes", ['designation' => 'Pyranomètre SP-110', 'quantite_demandee' => 2, 'prix_unitaire' => 15000, 'justification' => 'Mesure de l\'ensoleillement.'])->assertCreated();
        $ligne2 = $this->postJson("/api/v1/listes-achat/{$liste}/lignes", ['designation' => 'Capteur de courant INA219', 'quantite_demandee' => 3, 'prix_unitaire' => 2500])
            ->assertCreated()->assertJsonPath('data.total_estime', 37500)->assertJsonPath('data.lignes.1.total', 7500)->json('data.lignes.1.id');
        $this->changer($this->fatimata);
        $this->postJson("/api/v1/listes-achat/{$liste}/lignes", ['designation' => 'Câbles', 'quantite_demandee' => 1, 'prix_unitaire' => 500])->assertForbidden();
        $this->changer($this->amadou);
        $this->postJson("/api/v1/listes-achat/{$liste}/soumettre")->assertOk()->assertJsonPath('data.statut.code', 'SOUMISE');
        $this->patchJson("/api/v1/lignes-achat/{$ligne2}", ['quantite_demandee' => 5])->assertStatus(409);
        $this->getJson('/api/v1/listes-achat')->assertForbidden();

        // CSAF : budget, amendement, décision ligne par ligne.
        $this->changer($this->csaf);
        $detail = $this->getJson('/api/v1/listes-achat?statut=SOUMISE')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        [$l1, $l2] = [$detail['lignes'][0]['id'], $detail['lignes'][1]['id']];
        $decision = ['decision' => 'VALIDER', 'lignes' => [['id' => $l1, 'quantite_accordee' => 2], ['id' => $l2, 'quantite_accordee' => 2]]];
        $this->postJson("/api/v1/listes-achat/{$liste}/decision", $decision)->assertStatus(409);
        $this->putJson("/api/v1/equipes/{$this->projet->equipe_id}/budget", ['montant' => 30000, 'motif' => 'Dotation PFA.'])->assertOk();
        $this->putJson("/api/v1/listes-achat/{$liste}/amendement", ['motif' => 'Prix négocié chez le fournisseur.', 'lignes' => [['id' => $l1, 'prix_unitaire' => 12000]]])
            ->assertOk()->assertJsonPath('data.total_estime', 31500)->assertJsonPath('data.amendements.0.motif', 'Prix négocié chez le fournisseur.');
        $this->postJson("/api/v1/listes-achat/{$liste}/decision", ['decision' => 'VALIDER', 'lignes' => [['id' => $l1, 'quantite_accordee' => 2], ['id' => $l2, 'quantite_accordee' => 3]]])->assertStatus(409);
        $this->postJson("/api/v1/listes-achat/{$liste}/decision", ['decision' => 'VALIDER', 'lignes' => [['id' => $l1, 'quantite_accordee' => 2], ['id' => $l2, 'quantite_accordee' => 0]]])->assertStatus(422);
        $this->postJson("/api/v1/listes-achat/{$liste}/decision", $decision)->assertOk()
            ->assertJsonPath('data.statut.code', 'AJUSTEE')->assertJsonPath('data.total_valide', 29000)->assertJsonPath('data.lignes.1.statut.code', 'AJUSTEE');
        $this->assertSame(StatutProjet::ListeValidee, $this->statut());
        $this->putJson("/api/v1/equipes/{$this->projet->equipe_id}/budget", ['montant' => 20000, 'motif' => 'Réduction.'])->assertStatus(409);
        $this->getJson("/api/v1/equipes/{$this->projet->equipe_id}/budget/historique")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/listes-achat/{$liste}/transmission")->assertOk()->assertJsonPath('data.permissions.transmettre', false);
        $this->assertSame(StatutProjet::Approvisionnement, $this->statut());

        // Laboratoire : réception ligne par ligne, puis rapport.
        $this->changer($this->responsable);
        $transmission = $this->getJson('/api/v1/approvisionnements?etat=en_cours')->assertOk()->json('data.0');
        [$a1, $a2] = [$transmission['lignes'][0]['id'], $transmission['lignes'][1]['id']];
        $this->postJson("/api/v1/approvisionnements/{$transmission['id']}/rapport")->assertStatus(409);
        $this->patchJson("/api/v1/lignes-approvisionnement/{$a1}", ['statut' => 'RECUE', 'quantite_recue' => 2, 'prix_reel_unitaire' => 12500, 'emplacement_id' => $stock['emplacement']])->assertStatus(422);
        $this->patchJson("/api/v1/lignes-approvisionnement/{$a1}", ['statut' => 'RECUE', 'quantite_recue' => 3, 'prix_reel_unitaire' => 12500, 'emplacement_id' => $stock['emplacement'], 'modele_id' => $stock['capteur']])->assertStatus(422);
        $this->patchJson("/api/v1/lignes-approvisionnement/{$a1}", ['statut' => 'RECUE', 'quantite_recue' => 2, 'prix_reel_unitaire' => 12500, 'fournisseur' => 'Électro Faso', 'emplacement_id' => $stock['emplacement'], 'modele_id' => $stock['capteur']])->assertOk();
        $this->patchJson("/api/v1/lignes-approvisionnement/{$a2}", ['statut' => 'INDISPONIBLE'])->assertStatus(422);
        $this->patchJson("/api/v1/lignes-approvisionnement/{$a2}", ['statut' => 'INDISPONIBLE', 'motif_indisponibilite' => 'Rupture chez tous les fournisseurs.'])->assertOk();
        $this->postJson("/api/v1/approvisionnements/{$transmission['id']}/rapport", ['commentaire' => 'INA219 en rupture.'])->assertCreated()->assertJsonPath('data.total_reel', 25000);
        $this->assertSame(StatutProjet::MaterielPret, $this->statut());

        // Remise : 4 lignes (Arduino, résistances, 2 pyranomètres achetés).
        $bon = $this->postJson("/api/v1/projets/{$this->projet->id}/remise")->assertCreated()->assertJsonCount(4, 'data.lignes')->json('data');
        $this->postJson("/api/v1/projets/{$this->projet->id}/remise")->assertStatus(409);
        $lignes = collect(array_values((array) $bon['lignes']));
        $pyranometres = $lignes->where('designation', 'Pyranomètre SP-110')->values();
        foreach ($lignes->whereNotIn('id', [$pyranometres[1]['id']]) as $l) {
            $this->patchJson("/api/v1/lignes-remise/{$l['id']}", ['statut' => 'REMISE', 'quantite_remise' => $l['quantite_attendue']])->assertOk();
        }
        $this->patchJson("/api/v1/lignes-remise/{$pyranometres[1]['id']}", ['statut' => 'MANQUANTE', 'quantite_remise' => 0, 'commentaire' => 'Arrivé cassé.'])->assertOk();
        $this->assertSame(80, $lot->fresh()?->quantite_totale);

        $this->changer($this->fatimata);
        $this->postJson("/api/v1/lignes-remise/{$pyranometres[1]['id']}/achat-personnel", ['designation' => 'Pyranomètre SP-110', 'prix_declare' => 14000])->assertCreated();
        $this->postJson("/api/v1/remises/{$bon['id']}/accuse", ['type_piece' => 'CARTE_ETUDIANT'])->assertOk()->assertJsonPath('data.permissions.deja_signe', true);
        $this->postJson("/api/v1/remises/{$bon['id']}/confirmation")->assertForbidden();
        $this->changer($this->amadou);
        $this->postJson("/api/v1/remises/{$bon['id']}/confirmation")->assertStatus(409);
        $this->postJson("/api/v1/remises/{$bon['id']}/accuse", ['type_piece' => 'CNIB', 'reference_piece' => 'B1234567'])->assertOk();
        $this->postJson("/api/v1/remises/{$bon['id']}/confirmation")->assertOk()->assertJsonPath('data.statut.code', 'CONFIRME');
        $this->assertSame(StatutProjet::Realisation, $this->statut());
        $this->getJson('/api/v1/me/tableau-de-bord')->assertOk()->assertJsonPath('data.depense_reelle', 39000)->assertJsonPath('data.taux_reemploi', 0);
        $this->getJson("/api/v1/projets/{$this->projet->id}/budget")->assertOk()->assertJsonPath('data.depense_ecole', 25000)->assertJsonPath('data.achats_personnels', 14000)->assertJsonPath('data.restant', 1000);
        $this->changer($this->chef);
        $this->getJson('/api/v1/departement/depenses')->assertOk()->assertJsonPath('data.0.depense_reelle', 39000)->assertJsonPath('data.0.budget', 30000)
            ->assertJsonPath('data.0.depense_ecole', 25000)->assertJsonPath('data.0.depassement', false);
        $this->getJson('/api/v1/me/tableau-de-bord')->assertOk()->assertJsonPath('data.depense_reelle', 39000);
        $this->changer($this->amadou);
        $materiel = $this->tableau($this->getJson("/api/v1/projets/{$this->projet->id}/materiel")->assertOk()->assertJsonCount(3, 'data.remis'), 'data.remis');

        // L'encadrante voit le matériel emprunté ; un défaut est signalé puis traité.
        $this->changer($this->encadrant);
        $this->getJson('/api/v1/materiel-emprunte')->assertOk()->assertJsonCount(3, 'data');
        $this->changer($this->fatimata);
        $arduino = (array) $materiel->firstWhere('designation', 'Arduino Uno R3');
        $this->postJson("/api/v1/stock/composants/{$arduino['composant_id']}/defauts", ['description' => 'Le port USB ne répond plus.'])->assertCreated();
        $this->changer($this->responsable);
        $defaut = $this->getJson('/api/v1/defauts?statut=OUVERT')->assertOk()->json('data.0.id');
        $this->postJson("/api/v1/defauts/{$defaut}/decision", ['decision' => 'HORS_SERVICE', 'commentaire' => 'Carte remplacée.'])->assertOk();
        $this->assertSame('HORS_SERVICE', Composant::query()->findOrFail((string) $arduino['composant_id'])->etat->value);

        // Restitution : fiche de passation confirmée d'abord, chaque composant inspecté une fois.
        $restants = $this->tableau($this->getJson("/api/v1/projets/{$this->projet->id}/materiel"), 'data.remis')->where('en_cours', true)->values();
        $this->assertCount(2, $restants);
        $this->postJson("/api/v1/projets/{$this->projet->id}/restitution", ['lignes' => []])->assertStatus(409);
        FichePassation::create(['projet_id' => $this->projet->id, 'redacteur_id' => $this->amadou->id, 'etat_prototype' => 'FONCTIONNEL', 'statut' => 'CONFIRMEE']);
        $saisie = $restants->map(fn (array $r): array => [
            'affectation_id' => $r['id'],
            'etat' => 'BON_ETAT',
            'decision' => $r['propriete'] === 'Étudiant' ? 'RENDU_PROPRIETAIRE' : 'REINTEGRE',
        ])->all();
        $this->postJson("/api/v1/projets/{$this->projet->id}/restitution", ['lignes' => array_slice($saisie, 0, 1)])->assertStatus(422);
        $this->postJson("/api/v1/projets/{$this->projet->id}/restitution", ['lignes' => $saisie])->assertCreated();
        $this->assertSame(2, Composant::where('etat', 'DISPONIBLE')->where('modele_id', $stock['capteur'])->count());
        $this->assertSame(1, Composant::where('etat', 'SORTI')->where('propriete', 'ETUDIANT')->count());
        $this->getJson("/api/v1/projets/{$this->projet->id}/materiel")->assertJsonPath('data.restitue', true);

        // Réemploi : un pyranomètre restitué repart vers un nouveau projet au lieu d'être racheté.
        ModeleComposant::query()->whereKey($stock['capteur'])->update(['prix_indicatif' => 45000]);
        $equipe2 = Equipe::create(['annee_id' => $this->projet->annee_id, 'departement_id' => $this->gi->id, 'nom' => 'Solaire 2', 'type_projet' => 'PFA', 'statut' => 'ACTIVE']);
        $sujet2 = Sujet::create(['departement_id' => $this->gi->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $this->encadrant->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE', 'titre' => 'Suivi solaire, version 2']);
        $suivant = Projet::create(['equipe_id' => $equipe2->id, 'sujet_id' => $sujet2->id, 'annee_id' => $this->projet->annee_id, 'departement_id' => $this->gi->id,
            'titre' => 'Suivi solaire, version 2', 'type_projet' => 'PFA', 'statut' => StatutProjet::Realisation, 'mode_affectation' => 'CHOIX_CATALOGUE', 'date_affectation' => now()]);
        $dejaServi = (string) Affectation::where('statut', 'CLOTUREE')->whereIn('composant_id', Composant::where('modele_id', $stock['capteur'])->where('etat', 'DISPONIBLE')->select('id'))->value('composant_id');
        Affectation::create(['composant_id' => $dejaServi, 'projet_id' => $suivant->id, 'remis_le' => now()->addMinute(), 'statut' => 'EN_COURS']);
        $this->changer(Utilisateur::factory()->profil(TypeProfil::Administrateur)->create());
        $this->getJson('/api/v1/admin/tableau-de-bord')->assertOk()
            ->assertJsonPath('data.materiel.economies_reemploi', 45000)
            ->assertJsonPath('data.materiel.plus_empruntes.0.designation', 'Pyranomètre SP-110')
            ->assertJsonPath('data.materiel.plus_empruntes.0.emprunts', 3)
            ->assertJsonPath('data.materiel.projets_documentes', 0)
            ->assertJsonPath('data.materiel.taux_reemploi', 25);
        $this->assertGreaterThan(0, $this->getJson('/api/v1/admin/tableau-de-bord')->json('data.materiel.suivis'));
    }

    public function test_inventaire_physique_non_compte_et_regularisation(): void
    {
        $stock = $this->preparerStock();
        $lot = Lot::firstOrFail();
        $inventaire = $this->postJson('/api/v1/inventaires', ['laboratoire_id' => $this->labo->id])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/inventaires', ['laboratoire_id' => $this->labo->id])->assertStatus(409);
        $lignes = $this->tableau($this->getJson("/api/v1/inventaires/{$inventaire}")->assertOk()->assertJsonCount(3, 'data.lignes'), 'data.lignes');
        $this->postJson("/api/v1/inventaires/{$inventaire}/cloture")->assertStatus(409);
        $composants = $lignes->where('type', 'Composant')->values();
        $this->putJson("/api/v1/inventaires/{$inventaire}/lignes/{$composants[0]['id']}", ['quantite_reelle' => 2])->assertStatus(422);
        $this->putJson("/api/v1/inventaires/{$inventaire}/lignes/{$composants[0]['id']}", ['quantite_reelle' => 1])->assertOk();
        $this->putJson("/api/v1/inventaires/{$inventaire}/lignes/{$composants[1]['id']}", ['quantite_reelle' => 0])->assertOk();
        $this->postJson("/api/v1/inventaires/{$inventaire}/cloture")->assertStatus(409);
        $this->putJson("/api/v1/inventaires/{$inventaire}/lignes/{$lignes->firstWhere('type', 'Lot')['id']}", ['quantite_reelle' => 93])->assertOk();
        $this->postJson("/api/v1/inventaires/{$inventaire}/cloture")->assertOk();
        $this->assertSame(93, $lot->fresh()?->quantite_totale);
        $this->assertSame(1, Composant::where('modele_id', $stock['arduino'])->where('etat', 'SORTI')->count());
        $this->getJson('/api/v1/inventaires')->assertOk()->assertJsonPath('data.0.ecarts', 2);

        // Ajustement de lot motivé, sans descendre sous la quantité réservée.
        $this->postJson("/api/v1/stock/lots/{$lot->id}/ajustement", ['delta' => -100, 'motif' => 'Casse.'])->assertStatus(409);
        $this->postJson("/api/v1/stock/lots/{$lot->id}/ajustement", ['delta' => -3, 'motif' => 'Casse.'])->assertOk()->assertJsonPath('data.quantite_totale', 90);
    }

    public function test_import_etiquettes_et_droits_d_acces(): void
    {
        $this->preparerStock();
        $csv = "reference;emplacement;identifiant;origine;date_acquisition\nARD-UNO-R3;Armoire A;EPO-TEST-1;DON;01/10/2025\nINCONNU;Armoire A;;;\n";
        $this->post('/api/v1/stock/composants/import', ['fichier' => UploadedFile::fake()->createWithContent('stock.csv', $csv)])->assertStatus(422)->assertJsonValidationErrors('fichier');
        $csv = "reference;emplacement;identifiant;origine;date_acquisition\nARD-UNO-R3;Armoire A;EPO-TEST-1;DON;01/10/2025\nArduino Uno R3;armoire a;;;\n";
        $this->post('/api/v1/stock/composants/import', ['fichier' => UploadedFile::fake()->createWithContent('stock.csv', $csv)])->assertCreated()->assertJsonPath('data.importes', 2);
        $this->assertSame('DON', Composant::where('identifiant', 'EPO-TEST-1')->firstOrFail()->origine->value);
        $ids = Composant::limit(3)->pluck('id')->all();
        $this->post('/api/v1/stock/etiquettes', ['ids' => $ids])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, Composant::query()->findOrFail((string) $ids[0])->impressions_etiquette);

        $this->changer($this->amadou);
        $this->getJson('/api/v1/stock/catalogue?q=arduino')->assertOk()->assertJsonPath('data.0.disponible', 4);
        $this->getJson('/api/v1/stock/composants')->assertForbidden();
        $this->postJson('/api/v1/stock/modeles', ['designation' => 'X'])->assertForbidden();
        $this->getJson('/api/v1/budgets')->assertForbidden();
        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['composant_id' => $ids[0], 'quantite' => 1])->assertStatus(409);

        $autreResponsable = Utilisateur::factory()->profil(TypeProfil::ResponsableLaboratoire)->create();
        $autreLabo = Laboratoire::create(['nom' => 'Laboratoire d\'Informatique', 'code' => 'LABINFO']);
        $autreLabo->responsables()->attach($autreResponsable->id);
        $this->changer($autreResponsable);
        $this->getJson('/api/v1/stock/composants')->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson("/api/v1/stock/composants/{$ids[0]}/hors-service", ['motif' => 'Test'])->assertForbidden();
    }

    public function test_reservation_expiree_et_aucun_achat(): void
    {
        $stock = $this->preparerStock();
        $this->projet->forceFill(['laboratoire_id' => $this->labo->id])->save();
        $this->changer($this->amadou);
        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['composant_id' => $stock['composants'][0], 'quantite' => 1])->assertCreated()
            ->assertJsonPath('data.origine', 'Stock');
        $this->travel(11)->days();
        $this->assertSame(0, Artisan::call('reservations:expirer'));
        $this->assertSame('DISPONIBLE', Composant::query()->findOrFail($stock['composants'][0])->etat->value);
        $this->travelBack();

        $this->postJson("/api/v1/projets/{$this->projet->id}/reservations", ['composant_id' => $stock['composants'][1], 'quantite' => 1])->assertCreated();
        $this->postJson("/api/v1/projets/{$this->projet->id}/aucun-achat", ['motif' => 'Le stock suffit.'])->assertOk();
        $this->assertSame(StatutProjet::MaterielPret, $this->statut());
        $this->travel(30)->days();
        Artisan::call('reservations:expirer');
        $this->assertSame('RESERVE', Composant::query()->findOrFail($stock['composants'][1])->etat->value);
    }
}
