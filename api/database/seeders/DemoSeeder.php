<?php

namespace Database\Seeders;

use App\Actions\Achats\GestionAchats;
use App\Actions\Entreprises\GestionEntreprises;
use App\Actions\Laboratoire\GestionReservations;
use App\Actions\Laboratoire\GestionStock;
use App\Actions\Suivi\GestionRencontres;
use App\Actions\Suivi\GestionSuivi;
use App\Actions\Sujets\GestionSujets;
use App\Enums\ActionAudit;
use App\Enums\EtatComposant;
use App\Enums\ModeAffectation;
use App\Enums\ModeSuivi;
use App\Enums\NatureEcheance;
use App\Enums\OrigineComposant;
use App\Enums\ProprieteComposant;
use App\Enums\RoleEncadrement;
use App\Enums\RoleEquipe;
use App\Enums\StatutAffectation;
use App\Enums\StatutAnnee;
use App\Enums\StatutCompte;
use App\Enums\StatutDemandeEntreprise;
use App\Enums\StatutEquipe;
use App\Enums\StatutMembre;
use App\Enums\StatutProjet;
use App\Enums\StatutSujet;
use App\Enums\TypeDocument;
use App\Enums\TypeEmplacement;
use App\Enums\TypeListe;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Models\Administrateur;
use App\Models\Affectation;
use App\Models\AnneeAcademique;
use App\Models\CategorieComposant;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\Composant;
use App\Models\DemandeCompteEntreprise;
use App\Models\Departement;
use App\Models\Document;
use App\Models\Echeance;
use App\Models\Emplacement;
use App\Models\Encadrement;
use App\Models\Enseignant;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Etablissement;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\GrilleEvaluation;
use App\Models\Institut;
use App\Models\Laboratoire;
use App\Models\Lot;
use App\Models\MembreEquipe;
use App\Models\ModeleComposant;
use App\Models\Projet;
use App\Models\ProjetArchive;
use App\Models\RegleDepartement;
use App\Models\RepresentantEntreprise;
use App\Models\RessourceProjet;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Notifications\InscriptionEnAttente;
use App\Notifications\InvitationEquipeRecue;
use App\Services\JournalAuditService;
use App\Support\Demo;
use App\Support\Fichiers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jeu de démonstration réaliste (École Polytechnique de Ouagadougou), réservé au DÉVELOPPEMENT.
 * Mot de passe commun : variable DEMO_PASSWORD du fichier .env (voir README).
 */
class DemoSeeder extends Seeder
{
    /**
     * Un compte de démonstration par profil (connexion directe).
     *
     * @var array<string, array{0: string, 1: string, 2: TypeProfil}>
     */
    public const COMPTES = [
        'admin@epotracer.local' => ['Sawadogo', 'Aminata', TypeProfil::Administrateur],
        'etudiant@epotracer.local' => ['Ouedraogo', 'Amadou', TypeProfil::Etudiant],
        'enseignant@epotracer.local' => ['Kaboré', 'Issouf', TypeProfil::Enseignant],
        'csaf@epotracer.local' => ['Compaoré', 'Mariam', TypeProfil::Csaf],
        'labo@epotracer.local' => ['Zongo', 'Paul', TypeProfil::ResponsableLaboratoire],
        'entreprise@epotracer.local' => ['Traoré', 'Salif', TypeProfil::Entreprise],
    ];

    private string $motDePasse;

    public function run(): void
    {
        $production = app()->isProduction();
        if ($production && ! Demo::autorisee()) {
            throw new RuntimeException('Le jeu de démonstration n\'est autorisé en production qu\'avec DEMO_AUTORISEE=true.');
        }
        // Même variable DEMO_PASSWORD : obligatoire et personnelle en production, valeur de développement sinon.
        $motDePasse = (string) ($production ? config('deploiement.demo.mot_de_passe') : config('securite.demo_password'));
        if ($production && ($motDePasse === '' || $motDePasse === Demo::MOT_DE_PASSE_DEVELOPPEMENT)) {
            throw new RuntimeException('En production, choisissez un mot de passe de démonstration (DEMO_PASSWORD), différent de celui du développement.');
        }
        $this->motDePasse = Hash::make($motDePasse);

        $this->etablissement();
        [$departements, $classes] = $this->organisation();
        $laboratoires = $this->laboratoires();

        $admin = $this->compte('admin@epotracer.local', 'Sawadogo', 'Aminata', TypeProfil::Administrateur);
        Administrateur::updateOrCreate(['utilisateur_id' => $admin->id], ['fonction' => 'Responsable de la scolarité'])
            ->forceFill(['mot_de_passe_par_defaut' => $this->motDePasse, 'mot_de_passe_par_defaut_defini_le' => now()])->save();

        $this->enseignants($departements);
        $this->personnel($laboratoires);
        $this->etudiants($departements, $classes);
        $this->entreprises($departements);
        $this->equipes($departements);
        $this->sujets($departements);
        $this->suivi($departements);
        $this->achats($laboratoires);
        $this->stockComplementaire($laboratoires);
        $this->evaluations();
        $this->archives($departements);
        $this->alias();
    }

    /**
     * Projets antérieurs archivés (années passées, avant EPOTracer), publiés : ils nourrissent la base de
     * connaissances et les « Projets similaires ».
     *
     * @param  array<string, Departement>  $departements
     */
    private function archives(array $departements): void
    {
        if (ProjetArchive::exists()) {
            return;
        }
        $admin = Utilisateur::where('email', 'admin@epotracer.local')->firstOrFail();
        $fiches = [
            ['GE', '2022-2023', 'PFA', 'Station météorologique solaire pour parcelles agricoles', 'PFA-2023-004',
                'Station autonome alimentée par un panneau solaire, qui mesure température, humidité, pluviométrie et vent, et envoie les relevés par LoRa à une passerelle.',
                ['météo', 'agriculture', 'LoRa', 'énergie solaire'], 'PARTIEL',
                'Portée LoRa limitée à 300 m en zone boisée ; pluviomètre à auget mal étalonné.', 'Antenne directionnelle, étalonnage du pluviomètre, tableau de bord web pour les agriculteurs.',
                ['Rasmata Zongo', 'Lassané Tiendrébéogo', 'Haoua Diallo'], ['Clarisse Zoungrana'], ['ESP32 DevKit V1', 'Capteur DHT22', 'Module LoRa SX1276', 'Panneau solaire 10 W'],
                [['Documentation LoRa (Semtech)', 'https://www.semtech.com/lora'], ['Guide ESP32 (Espressif)', 'https://docs.espressif.com/projects/esp-idf/']]],
            ['GE', '2021-2022', 'PFA', 'Irrigation automatique goutte à goutte', 'PFA-2022-011',
                'Arrosage piloté par l\'humidité du sol, avec électrovanne et réservoir surélevé ; consignes réglables par SMS.',
                ['irrigation', 'agriculture', 'humidité du sol', 'GSM'], 'FONCTIONNEL',
                'Corrosion rapide des sondes résistives ; coupures de réseau GSM.', 'Sondes capacitives, envoi groupé des SMS, alimentation solaire.',
                ['Boureima Bonkoungou', 'Clémence Somé'], ['Clarisse Zoungrana'], ['Arduino Uno R3', 'Relais 5 V', 'Électrovanne 12 V', 'Module GSM SIM800L'],
                [['Documentation Arduino', 'https://docs.arduino.cc/']]],
            ['GI', '2022-2023', 'PFA', 'Pointeuse RFID pour le contrôle des présences', 'PFA-2023-017',
                'Les étudiants badgent à l\'entrée de la salle ; les présences remontent dans une application web consultable par l\'enseignant.',
                ['RFID', 'présences', 'application web', 'Arduino'], 'FONCTIONNEL',
                'Doublons quand un badge reste près du lecteur ; synchronisation lente en cas de coupure Wi-Fi.', 'File d\'attente locale hors ligne, intégration à l\'emploi du temps.',
                ['Yacouba Tapsoba', 'Bintou Kinda', 'Inoussa Kouanda'], ['Issouf Kaboré'], ['Arduino Uno R3', 'Lecteur RFID RC522', 'Écran OLED 0,96 pouce'],
                [['Documentation Arduino', 'https://docs.arduino.cc/']]],
            ['TEL', '2023-2024', 'PFE', 'Suivi de la consommation électrique d\'un bâtiment', 'PFE-2024-003',
                'Mesure du courant par pinces ampèremétriques non invasives, envoi des mesures toutes les minutes et tableau de bord des consommations par étage.',
                ['énergie', 'IoT', 'tableau de bord', 'MQTT'], 'NON_FONCTIONNEL',
                'Pinces sous-dimensionnées pour le tableau principal ; perte de données MQTT lors des redémarrages.', 'Pinces 100 A, persistance des messages MQTT, alertes de surconsommation.',
                ['Adama Bationo', 'Pauline Zoungrana'], ['Boukary Ouédraogo'], ['ESP32 DevKit V1', 'Capteur de courant INA219', 'Écran OLED 0,96 pouce'],
                [['Protocole MQTT', 'https://mqtt.org/']]],
        ];
        // Département → Filière (obligatoire) ; la classe d'origine reste un libellé libre.
        $origine = ['GE' => ['Énergies renouvelables', 'CI2 GE'], 'GI' => ['Génie Logiciel', 'CI2 GI'], 'TEL' => ['Réseaux et Télécoms', 'CI2 TEL']];
        foreach ($fiches as [$dep, $annee, $type, $titre, $reference, $resume, $mots, $etat, $difficultes, $pistes, $etudiants, $encadrants, $materiel, $liens]) {
            [$nomFiliere, $classe] = $origine[$dep];
            $archive = new ProjetArchive([
                'departement_id' => $departements[$dep]->id,
                'filiere_id' => Filiere::where('departement_id', $departements[$dep]->id)->where('nom', $nomFiliere)->value('id'),
                'classe' => $classe, 'annee' => $annee, 'type_projet' => $type, 'titre' => $titre, 'reference' => $reference,
                'resume' => $resume, 'mots_cles' => $mots, 'etat_prototype' => $etat, 'difficultes' => $difficultes, 'pistes_amelioration' => $pistes,
                'etudiants' => $etudiants, 'encadrants' => $encadrants, 'materiel' => array_map(fn (string $d): array => ['designation' => $d], $materiel),
            ]);
            $archive->forceFill(['cree_par_id' => $admin->id, 'publie' => true, 'publie_le' => now()->subMonths(2)])->save();
            foreach ($liens as [$libelle, $url]) {
                RessourceProjet::create(['archive_id' => $archive->id, 'type' => RessourceProjet::LIEN, 'libelle' => $libelle, 'url' => $url, 'ajoute_par_id' => $admin->id]);
            }
        }
    }

    /**
     * Stock plus fourni pour la démonstration (capteurs, modules, panneaux), chacun avec son étiquette.
     *
     * @param  array<string, Laboratoire>  $laboratoires
     */
    private function stockComplementaire(array $laboratoires): void
    {
        $paul = Utilisateur::where('email', 'labo@epotracer.local')->first();
        $armoire = Emplacement::where('laboratoire_id', $laboratoires['LEE']->id)->where('nom', 'Armoire A')->first();
        if ($paul === null || $armoire === null || ModeleComposant::where('reference', 'BME280')->exists()) {
            return;
        }
        $stock = app(GestionStock::class);
        $capteurs = CategorieComposant::where('libelle', 'Capteurs')->firstOrFail();
        $cartes = CategorieComposant::where('libelle', 'Cartes de développement')->firstOrFail();
        foreach ([
            [$capteurs, 'Capteur BME280', 'BME280', 5500, 3], [$capteurs, 'Module LoRa SX1276', 'SX1276', 7000, 2], [$capteurs, 'Lecteur RFID RC522', 'RC522', 3000, 2],
            [$cartes, 'Écran OLED 0,96 pouce', 'OLED-096', 3500, 3], [$cartes, 'Relais 5 V', 'RELAIS-5V', 1500, 4], [$cartes, 'Panneau solaire 10 W', 'PV-10W', 15000, 2],
        ] as [$categorie, $designation, $reference, $prix, $nombre]) {
            $modele = $stock->enregistrerModele(null, ['categorie_id' => $categorie->id, 'designation' => $designation, 'reference' => $reference, 'prix_indicatif' => $prix, 'mode_suivi' => ModeSuivi::Unitaire], $paul);
            for ($i = 0; $i < $nombre; $i++) {
                $stock->enregistrerComposant(['modele_id' => $modele->id, 'emplacement_id' => $armoire->id, 'origine' => 'ACHAT_ECOLE', 'date_acquisition' => '2025-03-10'], $paul);
            }
        }
    }

    /** Mode démonstration : adresses fictives remplacées par des alias de la boîte DEMO_EMAIL. */
    private function alias(): void
    {
        if (trim((string) config('deploiement.demo.email')) === '') {
            return;
        }
        $domaines = implode('|', array_map('preg_quote', Demo::DOMAINES));
        foreach (Utilisateur::all() as $compte) {
            if (preg_match('/@('.$domaines.')$/i', $compte->email)) {
                $compte->forceFill(['email' => Demo::adresse($compte->email)])->save();
            }
        }
        foreach (EtudiantAutorise::all() as $ligne) {
            if (preg_match('/@('.$domaines.')$/i', (string) $ligne->email)) {
                $ligne->forceFill(['email' => Demo::adresse((string) $ligne->email)])->save();
            }
        }
        // Pas d'adresse de réponse fictive dans les e-mails de démonstration.
        Etablissement::query()->update(['email_expediteur' => null]);
    }

    /** Grille d'évaluation, et projet antérieur parrainé par Faso Tech avec son évaluation publiée. */
    private function evaluations(): void
    {
        if (GrilleEvaluation::exists()) {
            return;
        }
        $admin = Utilisateur::where('email', 'admin@epotracer.local')->firstOrFail();
        $entreprises = app(GestionEntreprises::class);
        $grille = $entreprises->enregistrerGrille(null, 'Grille entreprise du projet tutoré', [
            ['intitule' => 'Qualité du prototype', 'description' => 'Fonctionnement, robustesse, finition.', 'bareme' => 20, 'poids' => 40],
            ['intitule' => 'Pertinence pour l\'entreprise', 'description' => 'Réponse au besoin exprimé.', 'bareme' => 20, 'poids' => 30],
            ['intitule' => 'Documentation et passation', 'description' => 'Rapport, schémas, code source.', 'bareme' => 10, 'poids' => 20],
            ['intitule' => 'Communication de l\'équipe', 'description' => null, 'bareme' => 10, 'poids' => 10],
        ], true, $admin);
        $station = Projet::where('titre', 'Station météo connectée à faible coût')->first();
        $salif = Utilisateur::where('email', 'entreprise@epotracer.local')->first();
        if ($station === null || $salif === null) {
            return;
        }
        $station->forceFill(['entreprise_parrain_id' => $salif->representant?->entreprise_id])->save();
        $criteres = $grille->criteres()->orderBy('position')->get();
        $entreprises->evaluer($station->refresh(), $grille, [
            ['critere_id' => $criteres[0]->id, 'note' => 15, 'commentaire' => 'Station fiable sur trois mois de mesures.'],
            ['critere_id' => $criteres[1]->id, 'note' => 17],
            ['critere_id' => $criteres[2]->id, 'note' => 7, 'commentaire' => 'Schéma du pluviomètre manquant.'],
            ['critere_id' => $criteres[3]->id, 'note' => 8],
        ], 'Projet réutilisable pour nos clients agricoles.', true, $salif);
    }

    /**
     * Stock des laboratoires, matériel déjà utilisé par le projet antérieur (réemploi), budgets des équipes,
     * réservations de Solaire Connect et sa liste d'achat soumise au CSAF.
     *
     * @param  array<string, Laboratoire>  $laboratoires
     */
    private function achats(array $laboratoires): void
    {
        if (Emplacement::exists()) {
            return;
        }
        $stock = app(GestionStock::class);
        $paul = Utilisateur::where('email', 'labo@epotracer.local')->firstOrFail();
        $armoire = $stock->creerEmplacement($laboratoires['LEE']->id, 'Armoire A', TypeEmplacement::StockCourant, 'Cartes et capteurs.', $paul);
        $tiroir = $stock->creerEmplacement($laboratoires['LEE']->id, 'Tiroirs consommables', TypeEmplacement::StockCourant, null, $paul);
        $anciens = $stock->creerEmplacement($laboratoires['LEE']->id, 'Entrepôt des anciens projets', TypeEmplacement::EntrepotAnciens, null, $paul);
        $stock->creerEmplacement($laboratoires['LABINFO']->id, 'Salle serveurs', TypeEmplacement::Atelier, null, $paul);
        $cartes = $stock->enregistrerCategorie(null, ['libelle' => 'Cartes de développement'], $paul);
        $capteurs = $stock->enregistrerCategorie(null, ['libelle' => 'Capteurs'], $paul);
        $passifs = $stock->enregistrerCategorie(null, ['libelle' => 'Composants passifs'], $paul);
        $modele = fn (CategorieComposant $c, string $designation, ?string $reference, ?int $prix, ModeSuivi $suivi): ModeleComposant => $stock->enregistrerModele(null,
            ['categorie_id' => $c->id, 'designation' => $designation, 'reference' => $reference, 'prix_indicatif' => $prix, 'mode_suivi' => $suivi], $paul);
        $arduino = $modele($cartes, 'Arduino Uno R3', 'ARD-UNO-R3', 9000, ModeSuivi::Unitaire);
        $esp = $modele($cartes, 'ESP32 DevKit V1', 'ESP32-DEVKIT', 6500, ModeSuivi::Unitaire);
        $dht = $modele($capteurs, 'Capteur DHT22', 'DHT22', 4000, ModeSuivi::Unitaire);
        $modele($capteurs, 'Capteur de courant INA219', 'INA219', 2500, ModeSuivi::Unitaire);
        $resistance = $modele($passifs, 'Résistance 10 kΩ', 'R-10K', 25, ModeSuivi::ParLot);
        $fils = $modele($passifs, 'Fils de connexion mâle-mâle', 'JMP-MM', 50, ModeSuivi::ParLot);
        foreach ([[$arduino, $armoire, 4], [$esp, $armoire, 3], [$dht, $armoire, 2]] as [$m, $e, $n]) {
            for ($i = 0; $i < $n; $i++) {
                $stock->enregistrerComposant(['modele_id' => $m->id, 'emplacement_id' => $e->id, 'origine' => 'ACHAT_ECOLE', 'date_acquisition' => '2024-10-15'], $paul);
            }
        }
        $stock->entreeLot($resistance->id, $tiroir->id, 500, 'Stock initial.', $paul);
        $stock->entreeLot($fils->id, $tiroir->id, 200, 'Stock initial.', $paul);

        // Le projet antérieur a utilisé un ESP32 et un DHT22, rendus en bon état : ils pourront être réemployés.
        $station = Projet::where('titre', 'Station météo connectée à faible coût')->first();
        if ($station !== null) {
            $station->forceFill(['laboratoire_id' => $laboratoires['LEE']->id])->save();
            foreach ([$esp, $dht] as $m) {
                $composant = Composant::create(['modele_id' => $m->id, 'emplacement_id' => $anciens->id, 'identifiant' => $stock->nouvelIdentifiant(),
                    'etat' => EtatComposant::Disponible, 'propriete' => ProprieteComposant::Ecole, 'origine' => OrigineComposant::AchatEcole, 'date_acquisition' => '2024-11-20']);
                Affectation::create(['composant_id' => $composant->id, 'projet_id' => $station->id, 'remis_le' => '2024-12-02 10:00:00', 'restitue_le' => '2025-07-01 10:00:00', 'statut' => StatutAffectation::Cloturee]);
            }
        }

        // Budgets fixés par le CSAF.
        $mariam = Utilisateur::where('email', 'csaf@epotracer.local')->firstOrFail();
        $achats = app(GestionAchats::class);
        foreach (Equipe::whereHas('projet')->with('annee')->get() as $equipe) {
            if ($equipe->annee->statut === StatutAnnee::Ouverte) {
                $achats->definirBudget($equipe, 75000, 'Dotation PFA de l\'année.', $mariam);
            }
        }

        // Solaire Connect : laboratoire, réservations (dont un ESP32 réemployé), liste d'achat soumise.
        $projet = Projet::where('titre', 'like', 'Système intelligent%')->first();
        $aicha = Utilisateur::where('email', 'aicha.sawadogo@etu.epo.bf')->first();
        $issouf = Utilisateur::where('email', 'enseignant@epotracer.local')->firstOrFail();
        if ($projet === null || $aicha === null) {
            return;
        }
        $reservations = app(GestionReservations::class);
        $reservations->affecterLaboratoire($projet, $laboratoires['LEE'], $issouf);
        $espAncien = Composant::where('modele_id', $esp->id)->where('emplacement_id', $anciens->id)->firstOrFail();
        $reservations->reserver($projet->refresh(), ['composant_id' => $espAncien->id, 'quantite' => 1], $aicha);
        $reservations->reserver($projet->refresh(), ['lot_id' => Lot::where('modele_id', $resistance->id)->value('id'), 'quantite' => 20], $aicha);
        $reservations->terminerExploration($projet->refresh(), $aicha);
        $liste = $achats->creerListe($projet->refresh(), TypeListe::Principale, $aicha);
        foreach ([
            ['designation' => 'Pyranomètre SP-110', 'quantite_demandee' => 1, 'prix_unitaire' => 38000, 'justification' => 'Mesure de l\'ensoleillement reçu par le panneau.'],
            ['designation' => 'Capteur de courant INA219', 'quantite_demandee' => 2, 'prix_unitaire' => 2500, 'justification' => 'Mesure du courant produit.'],
            ['designation' => 'Panneau solaire 20 W', 'quantite_demandee' => 1, 'prix_unitaire' => 22000, 'justification' => 'Banc d\'essai.'],
        ] as $ligne) {
            $achats->enregistrerLigne($liste, null, $ligne);
        }
        $achats->soumettre($liste->refresh(), $aicha);
    }

    /**
     * Suivi de l'année ouverte : échéances du département GI, rencontres (dont un compte rendu soumis),
     * un rapport déposé, une soutenance planifiée et un signalement sur le projet publié.
     *
     * @param  array<string, Departement>  $departements
     */
    private function suivi(array $departements): void
    {
        if (Echeance::exists()) {
            return;
        }
        $suivi = app(GestionSuivi::class);
        $rencontres = app(GestionRencontres::class);
        $issouf = Utilisateur::where('email', 'enseignant@epotracer.local')->firstOrFail();
        $awa = Utilisateur::where('email', 'awa.traore@epo.bf')->firstOrFail();
        $clarisse = Utilisateur::where('email', 'clarisse.zoungrana@epo.bf')->firstOrFail();

        foreach ([[NatureEcheance::ChoixSujet, 20], [NatureEcheance::ListeAchat, 40], [NatureEcheance::RetraitMateriel, 70], [NatureEcheance::DepotRapport, 150], [NatureEcheance::Soutenance, 170]] as [$nature, $jours]) {
            $suivi->fixerEcheance($departements['GI']->id, $nature, TypeProjet::Pfa, now()->addDays($jours)->toDateString(), $issouf);
        }

        $projet = Projet::where('titre', 'like', 'Système intelligent%')->first();
        $aicha = Utilisateur::where('email', 'aicha.sawadogo@etu.epo.bf')->first();
        if ($projet !== null && $aicha !== null) {
            // Rencontre tenue la semaine dernière, compte rendu soumis à l'encadrante.
            $tenue = $rencontres->planifier($projet, ['objet' => 'Lancement du projet et choix des capteurs', 'forme' => 'PRESENTIEL', 'lieu' => 'Laboratoire d\'Électronique', 'date_prevue' => now()->addHour()->toIso8601String()], $awa);
            $rencontres->terminer($tenue, $tenue->participants->mapWithKeys(fn ($p) => [$p->etudiant_id => true])->all(), $awa);
            $tenue->forceFill(['date_prevue' => now()->subWeek()->setTime(10, 0), 'date_initiale' => now()->subWeek()->setTime(10, 0), 'date_effective' => now()->subWeek()->setTime(11, 30)])->save();
            $rencontres->enregistrerCompteRendu($tenue, [
                'grandes_lignes' => 'Présentation du sujet, répartition des rôles et premier choix des capteurs (pyranomètre, capteur de courant INA219).',
                'recommandations' => 'Comparer deux microcontrôleurs avant de rédiger la liste d\'achat.',
                'etat_satisfaction' => 'SATISFAISANT',
            ], $aicha);
            $rencontres->soumettreCompteRendu($tenue->refresh(), $aicha);

            // Prochaine rencontre demandée par l'équipe.
            $rencontres->planifier($projet, ['objet' => 'Revue de la liste d\'achat', 'forme' => 'EN_LIGNE', 'lieu' => 'Lien de visioconférence envoyé par courriel', 'date_prevue' => now()->addDays(4)->setTime(15, 0)->toIso8601String()], $aicha);

            // Cahier des charges déposé par l'équipe.
            $chemin = 'projets/'.$projet->id.'/'.Str::random(32).'.pdf';
            Fichiers::disque()->put($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
            Document::create(['projet_id' => $projet->id, 'depose_par_id' => $aicha->id, 'type' => TypeDocument::CahierDesCharges, 'nom' => 'Cahier des charges - Solaire Connect.pdf',
                'chemin' => $chemin, 'format_mime' => 'application/pdf', 'taille_octets' => Fichiers::disque()->size($chemin)]);

            $suivi->planifierSoutenance($projet, now()->addDays(160)->setTime(9, 0)->toIso8601String(), 'Amphithéâtre A', [
                ['enseignant_id' => $issouf->id, 'role' => 'PRESIDENT'],
                ['enseignant_id' => $clarisse->id, 'role' => 'EXAMINATEUR'],
                ['enseignant_id' => $awa->id, 'role' => 'ENCADRANT'],
            ], $issouf);
        }

        $station = Projet::where('titre', 'Station météo connectée à faible coût')->first();
        $amadou = Utilisateur::where('email', 'etudiant@epotracer.local')->first();
        if ($station !== null && $amadou !== null) {
            $suivi->signaler($station, 'Le schéma de câblage du pluviomètre ne figure pas dans les documents publiés.', $amadou);
        }
    }

    /**
     * Sujets à chaque étape (catalogue, évaluation, soumis), un projet en cours et un projet antérieur publié.
     *
     * @param  array<string, Departement>  $departements
     */
    private function sujets(array $departements): void
    {
        if (Sujet::exists()) {
            return;
        }
        $gestion = app(GestionSujets::class);
        $issouf = Utilisateur::where('email', 'enseignant@epotracer.local')->firstOrFail();
        $awa = Utilisateur::where('email', 'awa.traore@epo.bf')->firstOrFail();
        $fiche = fn (string $titre, string $description, array $objectifs, array $taches, array $mots, string $niveau = 'CYCLE_INGENIEUR_1'): array => [
            'titre' => $titre, 'type_projet' => 'PFA', 'description' => $description,
            'objectif_general' => 'Concevoir, réaliser et valider '.mb_lcfirst($titre).'.',
            'objectifs_specifiques' => $objectifs, 'taches' => $taches, 'mots_cles' => $mots, 'niveau_etude' => $niveau,
            'competences' => 'Programmation, travail en équipe, rédaction technique',
            'bibliographies' => ['Sommerville, I. Software Engineering, Pearson, 2016.', 'Site web : Documentation Laravel – https://laravel.com/docs'],
        ];
        $soumettre = function (Utilisateur $auteur, array $donnees) use ($gestion): Sujet {
            $sujet = $gestion->creer($auteur, $donnees);
            $gestion->modifier($sujet, $donnees, $auteur);

            return $gestion->soumettre($sujet->refresh(), $auteur);
        };
        $accepter = function (Sujet $sujet) use ($gestion, $issouf): Sujet {
            $gestion->ouvrirEvaluation($sujet, $issouf);

            return $gestion->decider($sujet->refresh(), true, null, $issouf);
        };

        $photovoltaique = $accepter($soumettre($awa, $fiche(
            'Système intelligent d\'optimisation du rendement photovoltaïque',
            'Concevoir un système qui collecte les données d\'ensoleillement et de production d\'un panneau solaire, prédit la performance et ajuste automatiquement ses paramètres.',
            ['Étudier le fonctionnement des systèmes photovoltaïques.', 'Collecter et analyser les données environnementales et électriques.', 'Développer un algorithme d\'optimisation.'],
            ['Recherche bibliographique.', 'Choix des capteurs (Arduino, Raspberry Pi).', 'Développement logiciel et tests.'],
            ['Photovoltaïque', 'Intelligence artificielle', 'Système embarqué'],
        )));
        $accepter($soumettre($issouf, $fiche(
            'Plateforme de covoiturage pour les étudiants de l\'EPO',
            'Application web et mobile qui met en relation les étudiants pour partager les trajets vers le campus, avec un système de réputation.',
            ['Recueillir les besoins des étudiants.', 'Concevoir l\'architecture de l\'application.', 'Mettre en place la géolocalisation.'],
            ['Enquête auprès des étudiants.', 'Maquettage des écrans.', 'Développement et déploiement.'],
            ['Mobilité', 'Application web', 'Géolocalisation'],
        )));
        $enEvaluation = $soumettre($awa, $fiche(
            'Détection de maladies du manioc par vision par ordinateur',
            'Reconnaître à partir de photos de feuilles les principales maladies du manioc afin d\'aider les producteurs à réagir tôt.',
            ['Constituer un jeu d\'images annotées.', 'Entraîner un modèle de classification.'],
            ['Collecte d\'images sur le terrain.', 'Entraînement et évaluation du modèle.'],
            ['Vision par ordinateur', 'Agriculture', 'Apprentissage profond'], 'CYCLE_INGENIEUR_3',
        ));
        $gestion->ouvrirEvaluation($enEvaluation, $issouf);
        $soumettre($issouf, $fiche(
            'Tableau de bord énergétique du campus',
            'Suivre en temps réel la consommation électrique des bâtiments du campus et alerter en cas de dérive.',
            ['Recenser les compteurs et capteurs disponibles.', 'Concevoir le tableau de bord.'],
            ['Inventaire des points de mesure.', 'Développement du tableau de bord.'],
            ['Énergie', 'Tableau de bord', 'Internet des objets'],
        ));

        // Solaire Connect a choisi le sujet photovoltaïque ; Les Bâtisseurs choisiront dans le catalogue.
        $aicha = Utilisateur::where('email', 'aicha.sawadogo@etu.epo.bf')->first();
        if ($aicha !== null) {
            $gestion->choisir($photovoltaique->refresh(), $aicha);
        }

        // Idée d'équipe en brouillon.
        $amadou = Utilisateur::where('email', 'etudiant@epotracer.local')->first();
        if ($amadou !== null) {
            $gestion->creer($amadou, ['titre' => 'Application de suivi des absences par QR code', 'description' => 'Chaque étudiant scanne un QR code affiché en salle pour signaler sa présence.', 'mots_cles' => ['QR code', 'Présence']]);
        }

        // Projet antérieur (2024-2025), clôturé et publié : il peut être repris.
        $anterieure = AnneeAcademique::where('libelle', '2024-2025')->firstOrFail();
        $ancienne = Equipe::create(['annee_id' => $anterieure->id, 'departement_id' => $departements['GI']->id, 'nom' => 'Les Éclaireurs', 'type_projet' => TypeProjet::Pfa, 'statut' => StatutEquipe::Active]);
        $station = Sujet::create([
            'departement_id' => $departements['GI']->id, 'origine' => 'ENSEIGNANT', 'proposant_id' => $issouf->id, 'type_projet' => 'PFA', 'statut' => 'ATTRIBUE',
            'titre' => 'Station météo connectée à faible coût', 'description' => 'Station autonome à énergie solaire qui transmet température, humidité et pluviométrie.',
            'objectif_general' => 'Réaliser une station météo connectée à faible coût.', 'objectifs_specifiques' => ['Choisir les capteurs.', 'Transmettre les mesures.'],
            'taches' => ['Prototypage.', 'Tests sur le campus.'], 'mots_cles' => ['Météo', 'Internet des objets'], 'niveau_etude' => 'CYCLE_INGENIEUR_1',
            'bibliographies' => ['Banzi, M. Getting Started with Arduino, Maker Media, 2014.', 'Site web : OpenWeather – https://openweathermap.org'],
        ]);
        $gestion->transition($station, null, StatutSujet::Attribue, $issouf, 'Sujet repris de l\'année 2024-2025.');
        $projet = Projet::create([
            'equipe_id' => $ancienne->id, 'sujet_id' => $station->id, 'annee_id' => $anterieure->id, 'departement_id' => $departements['GI']->id,
            'titre' => $station->titre, 'type_projet' => TypeProjet::Pfa, 'statut' => StatutProjet::Cloture, 'mode_affectation' => ModeAffectation::ChoixCatalogue,
            'date_affectation' => '2024-11-15',
        ]);
        $projet->forceFill(['publie_base_connaissances' => true, 'publie_le' => '2025-07-10 10:00:00'])->save();
        Encadrement::create(['sujet_id' => $station->id, 'enseignant_id' => $issouf->id, 'role' => RoleEncadrement::Encadrant]);
    }

    /**
     * Quelques équipes de l'année ouverte : membres, chef et une invitation en attente.
     *
     * @param  array<string, Departement>  $departements
     */
    private function equipes(array $departements): void
    {
        foreach ($departements as $departement) {
            RegleDepartement::updateOrCreate(['departement_id' => $departement->id, 'type_projet' => TypeProjet::Pfa], ['taille_equipe_max' => 4]);
            RegleDepartement::updateOrCreate(['departement_id' => $departement->id, 'type_projet' => TypeProjet::Pfe], ['taille_equipe_max' => 3]);
        }

        $annee = AnneeAcademique::where('libelle', '2025-2026')->firstOrFail();
        $equipes = [
            ['Les Bâtisseurs', TypeProjet::Pfa, ['etudiant@epotracer.local', 'fatimata.kabore@etu.epo.bf', 'salimata.pare@etu.epo.bf'], ['drissa.yameogo@etu.epo.bf']],
            ['Solaire Connect', TypeProjet::Pfa, ['aicha.sawadogo@etu.epo.bf', 'ousmane.compaore@etu.epo.bf'], ['rasmata.zongo@etu.epo.bf']],
            ['Vision IA', TypeProjet::Pfe, ['mariam.sanou@etu.epo.bf', 'abdoul.ilboudo@etu.epo.bf'], []],
        ];

        foreach ($equipes as [$nom, $type, $membres, $invites]) {
            $comptes = Utilisateur::with('etudiant')->whereIn('email', [...$membres, ...$invites])->get()->keyBy('email');
            $chef = $comptes->get($membres[0]);
            if ($chef?->etudiant === null || Equipe::where('nom', $nom)->where('annee_id', $annee->id)->exists()) {
                continue;
            }
            $equipe = Equipe::create([
                'annee_id' => $annee->id,
                'departement_id' => $chef->etudiant->departement_id,
                'classe_id' => $chef->etudiant->classe_id,
                'nom' => $nom,
                'type_projet' => $type,
                'statut' => StatutEquipe::Active,
            ]);
            $journal = app(JournalAuditService::class);
            $journal->enregistrer(ActionAudit::CreationEquipe, $chef, $equipe, apres: ['nom' => $nom, 'type_projet' => $type->value]);
            foreach ($membres as $index => $email) {
                $compte = $comptes->get($email);
                if ($compte !== null) {
                    if ($index > 0) {
                        $journal->enregistrer(ActionAudit::InvitationEquipe, $chef, $equipe, apres: ['invite' => $compte->nom_complet]);
                        $journal->enregistrer(ActionAudit::AcceptationInvitation, $compte, $equipe);
                    }
                    MembreEquipe::create([
                        'equipe_id' => $equipe->id, 'etudiant_id' => $compte->id, 'annee_id' => $annee->id,
                        'statut' => StatutMembre::Acceptee, 'role' => $index === 0 ? RoleEquipe::Chef : RoleEquipe::Membre,
                    ]);
                }
            }
            foreach ($invites as $email) {
                $compte = $comptes->get($email);
                if ($compte !== null) {
                    MembreEquipe::create([
                        'equipe_id' => $equipe->id, 'etudiant_id' => $compte->id, 'annee_id' => $annee->id,
                        'statut' => StatutMembre::EnAttente, 'invite_par_id' => $chef->id,
                    ]);
                    $compte->notify(new InvitationEquipeRecue($equipe, $chef));
                    $journal->enregistrer(ActionAudit::InvitationEquipe, $chef, $equipe, apres: ['invite' => $compte->nom_complet]);
                }
            }
        }
    }

    private function etablissement(): void
    {
        $etablissement = Etablissement::courant();
        $etablissement->fill([
            'nom' => 'École Polytechnique de Ouagadougou',
            'sigle' => 'EPO',
            'ministere' => 'Ministère de l\'Enseignement supérieur, de la Recherche et de l\'Innovation',
            'secretariat' => 'Secrétariat Général',
            'direction' => 'Direction Générale',
            'direction_adjointe' => 'Direction Générale Adjointe chargée des Affaires Académiques et de la Vie de l\'École',
            'pays' => 'Burkina Faso',
            'devise' => 'Unité - Progrès - Justice',
            'ville' => 'Ouagadougou',
            'email_expediteur' => 'scolarite@epo.bf',
            'nom_expediteur' => 'EPOTracer · EPO',
        ])->save();

        AnneeAcademique::updateOrCreate(['libelle' => '2024-2025'], ['date_debut' => '2024-10-01', 'date_fin' => '2025-07-31', 'statut' => StatutAnnee::Cloturee]);
        AnneeAcademique::updateOrCreate(['libelle' => '2025-2026'], ['date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        AnneeAcademique::updateOrCreate(['libelle' => '2026-2027'], ['date_debut' => '2026-10-01', 'date_fin' => '2027-07-31', 'statut' => StatutAnnee::Preparation]);
    }

    /**
     * @return array{0: array<string, Departement>, 1: array<string, Classe>}
     */
    private function organisation(): array
    {
        $igit = Institut::updateOrCreate(['code' => 'IGIT'], ['nom' => 'Institut du Génie Informatique et Télécommunications']);
        $igee = Institut::updateOrCreate(['code' => 'IGEE'], ['nom' => 'Institut du Génie Électrique et Énergétique']);

        $structure = [
            'GI' => [$igit, 'Génie Informatique', ['Génie Logiciel' => ['CI1 GI', 'CI2 GI'], 'Intelligence Artificielle' => ['CI3 IA']]],
            'TEL' => [$igit, 'Télécommunications', ['Réseaux et Télécoms' => ['CI1 TEL', 'CI2 TEL']]],
            'GE' => [$igee, 'Génie Électrique', ['Énergies renouvelables' => ['CI1 GE', 'CI2 GE']]],
        ];

        $departements = [];
        $classes = [];
        foreach ($structure as $code => [$institut, $nom, $filieres]) {
            $departement = Departement::updateOrCreate(['code' => $code], ['nom' => $nom, 'institut_id' => $institut->id, 'duree_reservation_jours' => 14]);
            $departements[$code] = $departement;
            foreach ($filieres as $nomFiliere => $nomsClasses) {
                $filiere = Filiere::updateOrCreate(['departement_id' => $departement->id, 'nom' => $nomFiliere]);
                foreach ($nomsClasses as $nomClasse) {
                    $classes[$nomClasse] = Classe::updateOrCreate(['filiere_id' => $filiere->id, 'nom' => $nomClasse], ['departement_id' => $departement->id]);
                }
            }
        }

        return [$departements, $classes];
    }

    /**
     * @return array<string, Laboratoire>
     */
    private function laboratoires(): array
    {
        return [
            'LABINFO' => Laboratoire::updateOrCreate(['code' => 'LABINFO'], ['nom' => 'Laboratoire d\'Informatique', 'description' => 'Postes de développement, cartes Arduino et Raspberry Pi.']),
            'LEE' => Laboratoire::updateOrCreate(['code' => 'LEE'], ['nom' => 'Laboratoire d\'Électronique et d\'Énergie', 'description' => 'Bancs de mesure, panneaux solaires, oscilloscopes.']),
        ];
    }

    /**
     * @param  array<string, Departement>  $departements
     */
    private function enseignants(array $departements): void
    {
        $liste = [
            ['enseignant@epotracer.local', 'Kaboré', 'Issouf', 'GI', 'Maître de conférences', 'Génie logiciel', true],
            ['awa.traore@epo.bf', 'Traoré', 'Awa', 'GI', 'Maître-assistante', 'Intelligence artificielle', false],
            ['boukary.ouedraogo@epo.bf', 'Ouédraogo', 'Boukary', 'TEL', 'Professeur titulaire', 'Réseaux mobiles', true],
            ['hamidou.sana@epo.bf', 'Sana', 'Hamidou', 'TEL', 'Assistant', 'Sécurité des réseaux', false],
            ['clarisse.zoungrana@epo.bf', 'Zoungrana', 'Clarisse', 'GE', 'Maître de conférences', 'Énergie solaire', true],
        ];

        foreach ($liste as [$email, $nom, $prenom, $code, $grade, $specialite, $chef]) {
            $enseignant = $this->compte($email, $nom, $prenom, TypeProfil::Enseignant);
            Enseignant::updateOrCreate(['utilisateur_id' => $enseignant->id], ['departement_id' => $departements[$code]->id, 'grade' => $grade, 'specialite' => $specialite]);
            if ($chef && ! ChefDepartement::where('departement_id', $departements[$code]->id)->whereNull('date_fin')->exists()) {
                ChefDepartement::create(['departement_id' => $departements[$code]->id, 'enseignant_id' => $enseignant->id, 'date_debut' => '2025-09-01']);
            }
        }

        // Invitations : l'une en cours, l'autre expirée (à renvoyer depuis l'écran Utilisateurs).
        $invite = $this->compte('moussa.bambara@epo.bf', 'Bambara', 'Moussa', TypeProfil::Enseignant, [
            'doit_changer_mot_de_passe' => true, 'mot_de_passe_expire_le' => now()->addDays(5),
        ]);
        Enseignant::updateOrCreate(['utilisateur_id' => $invite->id], ['departement_id' => $departements['GE']->id, 'grade' => 'Assistant']);
        $expire = $this->compte('rose.some@epo.bf', 'Somé', 'Rose', TypeProfil::Enseignant, [
            'doit_changer_mot_de_passe' => true, 'mot_de_passe_expire_le' => now()->subDays(2),
        ]);
        Enseignant::updateOrCreate(['utilisateur_id' => $expire->id], ['departement_id' => $departements['GI']->id, 'grade' => 'Assistante']);
    }

    /**
     * @param  array<string, Laboratoire>  $laboratoires
     */
    private function personnel(array $laboratoires): void
    {
        $this->compte('csaf@epotracer.local', 'Compaoré', 'Mariam', TypeProfil::Csaf);
        $paul = $this->compte('labo@epotracer.local', 'Zongo', 'Paul', TypeProfil::ResponsableLaboratoire);
        $rasmane = $this->compte('rasmane.nikiema@epo.bf', 'Nikiéma', 'Rasmané', TypeProfil::ResponsableLaboratoire);
        $laboratoires['LABINFO']->responsables()->syncWithoutDetaching([$paul->id]);
        $laboratoires['LEE']->responsables()->syncWithoutDetaching([$rasmane->id, $paul->id]);
    }

    /**
     * Liste officielle de 30 étudiants ; une partie s'est déjà inscrite.
     *
     * @param  array<string, Departement>  $departements
     * @param  array<string, Classe>  $classes
     */
    private function etudiants(array $departements, array $classes): void
    {
        $prenoms = ['Amadou', 'Fatimata', 'Salimata', 'Drissa', 'Arsène', 'Aïcha', 'Ousmane', 'Rasmata', 'Souleymane', 'Mariam',
            'Abdoul', 'Bintou', 'Yacouba', 'Adama', 'Inoussa', 'Pauline', 'Ibrahim', 'Awa', 'Seydou', 'Haoua',
            'Jean-Baptiste', 'Kadidia', 'Lassané', 'Nafissatou', 'Boureima', 'Clémence', 'Issaka', 'Zénabo', 'Moussa', 'Esther'];
        $noms = ['Ouedraogo', 'Kaboré', 'Paré', 'Yaméogo', 'Nikiéma', 'Sawadogo', 'Compaoré', 'Zongo', 'Traoré', 'Sanou',
            'Ilboudo', 'Kinda', 'Tapsoba', 'Bationo', 'Kouanda', 'Zoungrana', 'Belem', 'Ouattara', 'Coulibaly', 'Diallo',
            'Kiendrébéogo', 'Sana', 'Tiendrébéogo', 'Ouédraogo', 'Bonkoungou', 'Somé', 'Dabiré', 'Kafando', 'Rouamba', 'Konaté'];
        $repartition = ['CI1 GI', 'CI1 GI', 'CI1 GI', 'CI1 GI', 'CI1 GI', 'CI2 GI', 'CI2 GI', 'CI2 GI', 'CI2 GI', 'CI3 IA',
            'CI3 IA', 'CI3 IA', 'CI1 TEL', 'CI1 TEL', 'CI1 TEL', 'CI1 TEL', 'CI2 TEL', 'CI2 TEL', 'CI2 TEL', 'CI1 GE',
            'CI1 GE', 'CI1 GE', 'CI1 GE', 'CI2 GE', 'CI2 GE', 'CI2 GE', 'CI2 GE', 'CI1 GI', 'CI2 TEL', 'CI1 GE'];

        foreach ($prenoms as $i => $prenom) {
            $nom = $noms[$i];
            $classe = $classes[$repartition[$i]];
            $ine = sprintf('N%05d2025%02d', 12345 + $i * 7, $i + 1);
            $email = $i === 0 ? 'etudiant@epotracer.local' : $this->adresse($prenom, $nom);

            $ligne = EtudiantAutorise::updateOrCreate(['ine' => $ine], [
                'email' => $email,
                'institut_id' => $classe->departement->institut_id,
                'departement_id' => $classe->departement_id,
                'filiere_id' => $classe->filiere_id,
                'classe_id' => $classe->id,
            ]);

            // Les 12 premiers se sont inscrits et sont actifs.
            if ($i < 12) {
                $compte = $this->compte($email, $nom, $prenom, TypeProfil::Etudiant);
                Etudiant::updateOrCreate(['utilisateur_id' => $compte->id], [
                    'ine' => $ine, 'departement_id' => $classe->departement_id, 'classe_id' => $classe->id, 'filiere_id' => $classe->filiere_id,
                ]);
                $ligne->forceFill(['utilisateur_id' => $compte->id, 'inscrit_le' => now()->subDays(30 - $i)])->save();
            }
        }

        // Inscriptions hors liste officielle : en attente d'activation par l'administration.
        foreach ([['Ky', 'Thierry', 'N0999992025A1'], ['Barry', 'Oumou', 'N0999992025A2']] as [$nom, $prenom, $ine]) {
            $compte = $this->compte($this->adresse($prenom, $nom), $nom, $prenom, TypeProfil::Etudiant, ['statut' => StatutCompte::EnAttenteActivation]);
            Etudiant::updateOrCreate(['utilisateur_id' => $compte->id], ['ine' => $ine]);
            if ($compte->wasRecentlyCreated) {
                foreach (Utilisateur::where('type_profil', TypeProfil::Administrateur)->get() as $admin) {
                    $admin->notify(new InscriptionEnAttente($compte));
                }
            }
        }

        $nonConfirme = $this->compte('lamine.sore@exemple.bf', 'Soré', 'Lamine', TypeProfil::Etudiant, [
            'statut' => StatutCompte::EnAttenteConfirmation, 'email_verified_at' => null,
        ]);
        Etudiant::updateOrCreate(['utilisateur_id' => $nonConfirme->id], ['ine' => 'N0999992025A3']);

        $desactive = $this->compte('victor.kam@exemple.bf', 'Kam', 'Victor', TypeProfil::Etudiant, ['statut' => StatutCompte::Desactive]);
        Etudiant::updateOrCreate(['utilisateur_id' => $desactive->id], ['ine' => 'N0999992025A4', 'departement_id' => $departements['GE']->id]);
    }

    /**
     * @param  array<string, Departement>  $departements
     */
    private function entreprises(array $departements): void
    {
        $salif = $this->compte('entreprise@epotracer.local', 'Traoré', 'Salif', TypeProfil::Entreprise);
        $fasoTech = Entreprise::firstOrCreate(['raison_sociale' => 'Faso Tech SARL'], [
            'secteur_activite' => 'Services numériques', 'ville' => 'Ouagadougou', 'pays' => 'Burkina Faso', 'site_web' => 'https://faso-tech.example',
        ]);
        RepresentantEntreprise::updateOrCreate(['utilisateur_id' => $salif->id], ['entreprise_id' => $fasoTech->id, 'poste' => 'Directeur technique']);
        DemandeCompteEntreprise::firstOrCreate(['representant_id' => $salif->id], [
            'entreprise_id' => $fasoTech->id, 'departement_id' => $departements['GI']->id, 'statut' => StatutDemandeEntreprise::Validee,
        ]);

        // Demande en attente, visible par le chef du département Génie Électrique.
        $awa = $this->compte('direction@sahel-energie.example', 'Ouattara', 'Awa', TypeProfil::Entreprise, ['statut' => StatutCompte::EnAttenteActivation]);
        $sahel = Entreprise::firstOrCreate(['raison_sociale' => 'Sahel Énergie SA'], [
            'secteur_activite' => 'Énergie solaire', 'ville' => 'Bobo-Dioulasso', 'pays' => 'Burkina Faso',
        ]);
        RepresentantEntreprise::updateOrCreate(['utilisateur_id' => $awa->id], ['entreprise_id' => $sahel->id, 'poste' => 'Directrice générale']);
        DemandeCompteEntreprise::firstOrCreate(['representant_id' => $awa->id], [
            'entreprise_id' => $sahel->id, 'departement_id' => $departements['GE']->id, 'statut' => StatutDemandeEntreprise::EnAttente,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributs
     */
    private function compte(string $email, string $nom, string $prenom, TypeProfil $profil, array $attributs = []): Utilisateur
    {
        $compte = Utilisateur::firstOrNew(['email' => $email]);
        $compte->forceFill([
            'nom' => $nom,
            'prenom' => $prenom,
            'type_profil' => $profil,
            'statut' => StatutCompte::Actif,
            'email_verified_at' => now(),
            'doit_changer_mot_de_passe' => false,
            'mot_de_passe_expire_le' => null,
            ...$attributs,
        ]);
        $compte->setRawAttributes([...$compte->getAttributes(), 'password' => $this->motDePasse]);
        $compte->save();

        return $compte;
    }

    private function adresse(string $prenom, string $nom): string
    {
        return Str::slug($prenom, '.').'.'.Str::slug($nom, '.').'@etu.epo.bf';
    }
}
