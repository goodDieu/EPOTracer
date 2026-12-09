<?php

namespace Database\Seeders;

use App\Enums\ActionAudit;
use App\Enums\RoleEquipe;
use App\Enums\StatutAnnee;
use App\Enums\StatutCompte;
use App\Enums\StatutDemandeEntreprise;
use App\Enums\StatutEquipe;
use App\Enums\StatutMembre;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Models\Administrateur;
use App\Models\AnneeAcademique;
use App\Models\ChefDepartement;
use App\Models\Classe;
use App\Models\DemandeCompteEntreprise;
use App\Models\Departement;
use App\Models\Enseignant;
use App\Models\Entreprise;
use App\Models\Equipe;
use App\Models\Etablissement;
use App\Models\Etudiant;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\Institut;
use App\Models\Laboratoire;
use App\Models\MembreEquipe;
use App\Models\RegleDepartement;
use App\Models\RepresentantEntreprise;
use App\Models\Utilisateur;
use App\Notifications\InscriptionEnAttente;
use App\Notifications\InvitationEquipeRecue;
use App\Services\JournalAuditService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jeu de démonstration réaliste (École Polytechnique de Ouagadougou) — DÉVELOPPEMENT UNIQUEMENT.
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
        if (app()->isProduction()) {
            throw new RuntimeException('Le DemoSeeder est réservé au développement.');
        }

        $this->motDePasse = Hash::make((string) config('securite.demo_password'));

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
                    $classes[$nomClasse] = Classe::updateOrCreate(['departement_id' => $departement->id, 'nom' => $nomClasse], ['filiere_id' => $filiere->id]);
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
        $laboratoires['LEE']->responsables()->syncWithoutDetaching([$rasmane->id]);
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
