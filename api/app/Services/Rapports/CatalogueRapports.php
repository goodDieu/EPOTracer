<?php

namespace App\Services\Rapports;

use App\Enums\StatutAffectation;
use App\Enums\StatutListe;
use App\Enums\TypeProfil;
use App\Models\Affectation;
use App\Models\Composant;
use App\Models\Encadrement;
use App\Models\Equipe;
use App\Models\Evaluation;
use App\Models\LigneApprovisionnement;
use App\Models\ListeAchat;
use App\Models\Lot;
use App\Models\MembreEquipe;
use App\Models\MembreJury;
use App\Models\Projet;
use App\Models\ProjetArchive;
use App\Models\Rencontre;
use App\Models\Soutenance;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Services\Depenses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Rapports exportables (Excel, CSV, PDF), chacun limité au périmètre de l'utilisateur :
 * l'administration voit tout, le chef de département son département, l'enseignant ses projets,
 * l'étudiant son équipe, le CSAF les achats, le laboratoire son stock, l'entreprise ses projets parrainés.
 */
class CatalogueRapports
{
    /** Libellés des rubriques d'une archive à compléter. */
    private const RUBRIQUES = ['mots_cles' => 'mots clés', 'etudiants' => 'étudiants', 'etat_prototype' => 'état du prototype',
        'difficultes' => 'difficultés', 'pistes_amelioration' => 'pistes d\'amélioration', 'ressources' => 'ressources'];

    /** @var array<string, array{libelle: string, description: string, profils: list<string>}> */
    public const RAPPORTS = [
        'projets' => ['libelle' => 'Projets', 'description' => 'Projets, équipes, encadrement, étape et avancement.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'ENSEIGNANT', 'CSAF', 'RESPONSABLE_LABORATOIRE', 'ENTREPRISE', 'ETUDIANT']],
        'equipes' => ['libelle' => 'Équipes', 'description' => 'Composition des équipes et sujet attribué.', 'profils' => ['ADMINISTRATEUR', 'CHEF']],
        'sujets' => ['libelle' => 'Sujets', 'description' => 'Sujets proposés, origine, statut et encadrement.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'ENSEIGNANT']],
        'soutenances' => ['libelle' => 'Soutenances', 'description' => 'Calendrier, jury, résultats et notes.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'ENSEIGNANT', 'ETUDIANT']],
        'rencontres' => ['libelle' => 'Rencontres', 'description' => 'Réunions de suivi et état des comptes rendus.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'ENSEIGNANT', 'ETUDIANT']],
        'budgets' => ['libelle' => 'Budgets et dépenses', 'description' => 'Budget alloué, engagé et dépense réelle par équipe.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'CSAF']],
        'listes_achat' => ['libelle' => "Listes d'achat", 'description' => 'Listes soumises, décisions et montants.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'CSAF']],
        'approvisionnements' => ['libelle' => 'Approvisionnements', 'description' => 'Articles commandés, reçus au prix réel ou indisponibles.', 'profils' => ['ADMINISTRATEUR', 'CSAF', 'RESPONSABLE_LABORATOIRE']],
        'stock' => ['libelle' => 'Inventaire des composants', 'description' => 'Composants suivis à l\'unité, emplacement et état.', 'profils' => ['ADMINISTRATEUR', 'CSAF', 'RESPONSABLE_LABORATOIRE']],
        'consommables' => ['libelle' => 'Consommables', 'description' => 'Lots, quantités réservées et disponibles.', 'profils' => ['ADMINISTRATEUR', 'CSAF', 'RESPONSABLE_LABORATOIRE']],
        'reemploi' => ['libelle' => 'Réemploi du matériel', 'description' => 'Composants remis aux projets et réemplois.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'CSAF', 'RESPONSABLE_LABORATOIRE']],
        'evaluations' => ['libelle' => 'Évaluations des entreprises', 'description' => 'Évaluations publiées des projets parrainés.', 'profils' => ['ADMINISTRATEUR', 'CHEF', 'ENTREPRISE']],
        'projets_anterieurs' => ['libelle' => 'Projets antérieurs (archives)', 'description' => 'Projets des années passées : équipe, encadrement, état du prototype, publication et rubriques à compléter.', 'profils' => ['ADMINISTRATEUR', 'CHEF']],
        'comptes' => ['libelle' => 'Comptes utilisateurs', 'description' => 'Comptes, profils, statuts et dernière connexion.', 'profils' => ['ADMINISTRATEUR']],
    ];

    public function __construct(private readonly Depenses $depenses) {}

    /** @return list<string> */
    public static function profils(Utilisateur $u): array
    {
        $profils = [$u->type_profil->value];
        if ($u->departementDirigeId() !== null) {
            $profils[] = 'CHEF';
        }

        return $profils;
    }

    /** @return list<array{code: string, libelle: string, description: string}> */
    public function disponibles(Utilisateur $u): array
    {
        $profils = self::profils($u);
        $liste = [];
        foreach (self::RAPPORTS as $code => $r) {
            if (array_intersect($profils, $r['profils']) !== []) {
                $liste[] = ['code' => $code, 'libelle' => $r['libelle'], 'description' => $r['description']];
            }
        }

        return $liste;
    }

    public function autorise(Utilisateur $u, string $type): bool
    {
        return isset(self::RAPPORTS[$type]) && array_intersect(self::profils($u), self::RAPPORTS[$type]['profils']) !== [];
    }

    /** @return array{titre: string, entetes: list<string>, lignes: \Closure(): iterable<list<string|int|float|null>>, compte: \Closure(): int} */
    public function construire(Utilisateur $u, string $type): array
    {
        $titre = self::RAPPORTS[$type]['libelle'];
        $date = fn (?Carbon $d, bool $heure = false): string => $d === null ? '' : $d->format($heure ? 'd/m/Y H:i' : 'd/m/Y');
        $chef = $u->departementDirigeId();
        $admin = $u->estAdministrateur();

        [$requete, $entetes, $ligne] = match ($type) {
            'projets' => [
                $this->projetsVisibles($u)->with('equipe', 'departement', 'annee', 'laboratoire', 'entrepriseParrain', 'sujet.encadrements.enseignant')->orderBy('titre'),
                ['Projet', 'Équipe', 'Département', 'Année', 'Type', 'Étape', 'Avancement (%)', 'Encadrement', 'Laboratoire', 'Entreprise marraine'],
                fn (Projet $p): array => [$p->titre, $p->equipe->nom, $p->departement->nom, $p->annee->libelle, $p->type_projet->value, $p->statut->libelle(), $p->statut->avancement(),
                    $p->sujet->encadrements->map(fn (Encadrement $e): string => $e->enseignant->nom_complet)->implode(', '), $p->laboratoire?->nom, $p->entrepriseParrain?->raison_sociale],
            ],
            'equipes' => [
                Equipe::with('departement', 'classe.filiere', 'annee', 'membres.etudiant', 'projet')->when(! $admin, fn (Builder $q) => $q->where('departement_id', $chef))->orderBy('nom'),
                ['Équipe', 'Département', 'Filière', 'Classe', 'Année', 'Type', 'Membres', 'Chef d\'équipe', 'Projet'],
                fn (Equipe $e): array => [$e->nom, $e->departement->nom, $e->classe?->filiere->nom, $e->classe?->nom, $e->annee->libelle, $e->type_projet->value,
                    $e->membres->map(fn (MembreEquipe $m): string => $m->etudiant->nom_complet)->implode(', '),
                    $e->membres->first(fn (MembreEquipe $m): bool => $m->role?->value === 'CHEF')?->etudiant->nom_complet, $e->projet?->titre],
            ],
            'sujets' => [
                Sujet::with('departement', 'encadrements.enseignant', 'proposant', 'equipe', 'entreprise')
                    ->when(! $admin, fn (Builder $q) => $chef !== null ? $q->where('departement_id', $chef)
                        : $q->where(fn (Builder $s) => $s->where('proposant_id', $u->id)->orWhereHas('encadrements', fn (Builder $e) => $e->where('enseignant_id', $u->id))))
                    ->orderBy('titre'),
                ['Sujet', 'Origine', 'Statut', 'Type', 'Département', 'Encadrement'],
                fn (Sujet $s): array => [$s->titre, $s->libelleOrigine(), $s->statut->libelle(), $s->type_projet->value, $s->departement->nom,
                    $s->encadrements->map(fn (Encadrement $e): string => $e->enseignant->nom_complet)->implode(', ')],
            ],
            'soutenances' => [
                Soutenance::with('projet.equipe', 'jury.enseignant')->whereHas('projet', fn (Builder $q) => $q->whereIn('projets.id', $this->projetsVisibles($u)->select('projets.id'))
                    ->when($u->type_profil === TypeProfil::Enseignant && $chef === null, fn (Builder $x) => $x))
                    ->when($u->type_profil === TypeProfil::Enseignant && $chef === null, fn (Builder $q) => $q->orWhereHas('jury', fn (Builder $j) => $j->where('enseignant_id', $u->id)))
                    ->orderBy('date_soutenance'),
                ['Date', 'Lieu', 'Projet', 'Équipe', 'Jury', 'Statut', 'Résultat', 'Note /20'],
                fn (Soutenance $s): array => [$date($s->date_soutenance, true), $s->lieu, $s->projet->titre, $s->projet->equipe->nom,
                    $s->jury->map(fn (MembreJury $m): string => $m->enseignant->nom_complet.' ('.$m->role->libelle().')')->implode(', '), $s->statut->libelle(), $s->resultat,
                    $s->note !== null ? (float) $s->note : null],
            ],
            'rencontres' => [
                Rencontre::with('projet.equipe', 'enseignant', 'compteRendu')->whereIn('projet_id', $this->projetsVisibles($u)->select('projets.id'))->orderByDesc('date_prevue'),
                ['Date', 'Objet', 'Projet', 'Équipe', 'Enseignant', 'Statut', 'Compte rendu'],
                fn (Rencontre $r): array => [$date($r->date_prevue, true), $r->objet, $r->projet->titre, $r->projet->equipe->nom, $r->enseignant->nom_complet, $r->statut->libelle(),
                    $r->compteRendu?->statut->libelle() ?? ''],
            ],
            'budgets' => [
                Equipe::with('departement', 'projet', 'budget')->whereHas('projet')->when(! $admin && ! $u->estCsaf(), fn (Builder $q) => $q->where('departement_id', $chef))->orderBy('nom'),
                ['Équipe', 'Département', 'Projet', 'Budget (FCFA)', 'Engagé (FCFA)', 'Dépense réelle (FCFA)', 'Achats personnels (FCFA)', 'Restant (FCFA)'],
                function (Equipe $e): array {
                    $engage = $this->depenses->engageEquipe($e->id);
                    $ecole = $this->depenses->ecoleEquipe($e->id);
                    $budget = $e->budget?->montant;

                    return [$e->nom, $e->departement->nom, $e->projet?->titre, $budget, $engage, $ecole, $this->depenses->reelleEquipe($e->id) - $ecole, $budget === null ? null : $budget - $engage];
                },
            ],
            'listes_achat' => [
                ListeAchat::with('projet.equipe')->whereNot('statut', StatutListe::Brouillon)->when(! $admin && ! $u->estCsaf(), fn (Builder $q) => $q->whereHas('projet', fn (Builder $p) => $p->where('departement_id', $chef)))->orderByDesc('soumise_le'),
                ['Équipe', 'Projet', 'Version', 'Type', 'Statut', 'Soumise le', 'Total demandé (FCFA)', 'Total accordé (FCFA)'],
                fn (ListeAchat $l): array => [$l->projet->equipe->nom, $l->projet->titre, $l->version, $l->type->libelle(), $l->statut->libelle(), $date($l->soumise_le), $l->total_estime, $l->total_valide],
            ],
            'approvisionnements' => [
                LigneApprovisionnement::with('ligneAchat', 'transmission.liste.projet', 'transmission.laboratoire')
                    ->when($u->type_profil === TypeProfil::ResponsableLaboratoire, fn (Builder $q) => $q->whereHas('transmission', fn (Builder $t) => $t->whereIn('laboratoire_id', $u->laboratoiresGeres())))
                    ->orderBy('created_at'),
                ['Projet', 'Laboratoire', 'Article', 'Quantité accordée', 'Prix estimé (FCFA)', 'Statut', 'Quantité reçue', 'Prix réel unitaire (FCFA)', 'Total réel (FCFA)', 'Fournisseur'],
                fn (LigneApprovisionnement $l): array => [$l->transmission->liste->projet->titre, $l->transmission->laboratoire->nom, $l->ligneAchat->designation, $l->ligneAchat->quantite_accordee,
                    $l->ligneAchat->prix_unitaire, $l->statut->libelle(), $l->quantite_recue, $l->prix_reel_unitaire,
                    $l->quantite_recue !== null && $l->prix_reel_unitaire !== null ? $l->quantite_recue * $l->prix_reel_unitaire : null, $l->fournisseur],
            ],
            'stock' => [
                Composant::with('modele.categorie', 'emplacement.laboratoire', 'proprietaire')
                    ->when($u->type_profil === TypeProfil::ResponsableLaboratoire, fn (Builder $q) => $q->whereHas('emplacement', fn (Builder $e) => $e->whereIn('laboratoire_id', $u->laboratoiresGeres())))
                    ->orderBy('identifiant'),
                ['Identifiant', 'Désignation', 'Référence', 'Catégorie', 'Laboratoire', 'Emplacement', 'État', 'Origine', 'Propriété'],
                fn (Composant $c): array => [$c->identifiant, $c->modele->designation, $c->modele->reference, $c->modele->categorie->libelle, $c->emplacement?->laboratoire->nom,
                    $c->emplacement?->nom, $c->etat->libelle(), $c->origine->libelle(), $c->propriete->libelle().($c->proprietaire ? ' ('.$c->proprietaire->nom_complet.')' : '')],
            ],
            'consommables' => [
                Lot::with('modele', 'emplacement.laboratoire')
                    ->when($u->type_profil === TypeProfil::ResponsableLaboratoire, fn (Builder $q) => $q->whereHas('emplacement', fn (Builder $e) => $e->whereIn('laboratoire_id', $u->laboratoiresGeres())))
                    ->orderBy('created_at'),
                ['Consommable', 'Laboratoire', 'Emplacement', 'Total', 'Réservé', 'Disponible'],
                fn (Lot $l): array => [$l->modele->designation, $l->emplacement->laboratoire->nom, $l->emplacement->nom, $l->quantite_totale, $l->quantite_reservee, $l->quantite_totale - $l->quantite_reservee],
            ],
            'reemploi' => [
                Affectation::with('composant.modele', 'projet.equipe')->whereIn('projet_id', $this->projetsVisibles($u)->select('projets.id'))->orderBy('remis_le'),
                ['Projet', 'Équipe', 'Composant', 'Identifiant', 'Remis le', 'Restitué le', 'Réemployé'],
                fn (Affectation $a): array => [$a->projet->titre, $a->projet->equipe->nom, $a->composant->modele->designation, $a->composant->identifiant, $date($a->remis_le), $date($a->restitue_le),
                    Affectation::where('composant_id', $a->composant_id)->where('remis_le', '<', $a->remis_le)->where('statut', StatutAffectation::Cloturee)->exists() ? 'Oui' : 'Non'],
            ],
            'evaluations' => [
                Evaluation::with('projet.equipe', 'entreprise', 'grille')->where('statut', 'PUBLIEE')
                    ->when($u->type_profil === TypeProfil::Entreprise, fn (Builder $q) => $q->where('entreprise_id', $u->representant?->entreprise_id))
                    ->when($chef !== null, fn (Builder $q) => $q->whereHas('projet', fn (Builder $p) => $p->where('departement_id', $chef)))
                    ->orderByDesc('publiee_le'),
                ['Projet', 'Équipe', 'Entreprise', 'Grille', 'Note /20', 'Publiée le', 'Commentaire'],
                fn (Evaluation $e): array => [$e->projet->titre, $e->projet->equipe->nom, $e->entreprise->raison_sociale, $e->grille->intitule, $e->note_globale !== null ? (float) $e->note_globale : null,
                    $date($e->publiee_le), $e->commentaire],
            ],
            'projets_anterieurs' => [
                ProjetArchive::with('departement', 'filiere', 'ressources')->when(! $admin, fn (Builder $q) => $q->where('departement_id', $chef))->orderByDesc('annee')->orderBy('titre'),
                ['Projet', 'Année', 'Département', 'Filière', 'Classe', 'Type', 'État du prototype', 'Étudiants', 'Encadrants', 'Entreprise', 'Mots clés', 'Publication', 'Ressources', 'À compléter'],
                fn (ProjetArchive $a): array => [$a->titre, $a->annee, $a->departement->nom, $a->filiere->nom, $a->classe, $a->type_projet?->value, $a->etat_prototype?->libelle(), implode(', ', $a->etudiants),
                    implode(', ', $a->encadrants), $a->entreprise, implode(', ', $a->mots_cles), $a->publie ? 'Publié' : 'Brouillon', $a->ressources->count(),
                    implode(', ', array_map(fn (string $r): string => self::RUBRIQUES[$r] ?? $r, $a->rubriquesManquantes()))],
            ],
            'comptes' => [
                Utilisateur::query()->orderBy('nom')->orderBy('prenom'),
                ['Nom', 'Prénom', 'Adresse électronique', 'Profil', 'Statut', 'Dernière connexion'],
                fn (Utilisateur $x): array => [$x->nom, $x->prenom, $x->email, $x->type_profil->libelle(), $x->statut->libelle(), $date($x->derniere_connexion, true)],
            ],
            default => throw new \InvalidArgumentException('Rapport inconnu.'),
        };

        return [
            'titre' => $titre,
            'entetes' => $entetes,
            'compte' => fn (): int => (clone $requete)->count(),
            'lignes' => function () use ($requete, $ligne): \Generator {
                foreach ($requete->lazy(200) as $modele) {
                    yield $ligne($modele);
                }
            },
        ];
    }

    /** @return Builder<Projet> */
    private function projetsVisibles(Utilisateur $u): Builder
    {
        $requete = Projet::query();
        $chef = $u->departementDirigeId();

        return match (true) {
            $u->estAdministrateur(), $u->estCsaf() => $requete,
            $chef !== null => $requete->where('departement_id', $chef),
            $u->type_profil === TypeProfil::Enseignant => $requete->whereHas('sujet.encadrements', fn (Builder $q) => $q->where('enseignant_id', $u->id)),
            $u->type_profil === TypeProfil::Etudiant => $requete->whereHas('equipe.membres', fn (Builder $q) => $q->where('etudiant_id', $u->id)),
            $u->type_profil === TypeProfil::ResponsableLaboratoire => $requete->whereIn('laboratoire_id', $u->laboratoiresGeres()),
            $u->type_profil === TypeProfil::Entreprise => $requete->where('entreprise_parrain_id', $u->representant->entreprise_id ?? ''),
            default => $requete->whereRaw('false'),
        };
    }
}
