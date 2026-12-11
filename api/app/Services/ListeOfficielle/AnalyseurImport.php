<?php

namespace App\Services\ListeOfficielle;

use App\Models\Classe;
use App\Models\Departement;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\Institut;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Classe chaque ligne d'un import avant confirmation :
 * NOUVEAU, DEJA_PRESENT (identique, ignoré), DOUBLON (répété dans le fichier),
 * CONFLIT (INE ou e-mail déjà attribué à un autre étudiant), INVALIDE.
 */
final class AnalyseurImport
{
    public const NOUVEAU = 'NOUVEAU';

    public const DEJA_PRESENT = 'DEJA_PRESENT';

    public const DOUBLON = 'DOUBLON';

    public const CONFLIT = 'CONFLIT';

    public const INVALIDE = 'INVALIDE';

    private const MOTIF_INE = '/^[A-Z0-9]{6,30}$/';

    /**
     * @param  list<array{ligne: int, institut: string, departement: string, filiere: string, classe: string, ine: string, email: string}>  $lignes
     * @return array{lignes: list<array<string, mixed>>, resume: array<string, mixed>}
     */
    public function analyser(array $lignes): array
    {
        $existantsParIne = EtudiantAutorise::whereIn('ine', array_map(fn ($l) => mb_strtoupper($l['ine']), $lignes))
            ->get(['ine', 'email'])->keyBy('ine');
        $existantsParEmail = EtudiantAutorise::whereIn('email', array_map(fn ($l) => mb_strtolower($l['email']), $lignes))
            ->get(['ine', 'email'])->keyBy('email');

        // Un département ou un institut est reconnu par son nom ou par son code (« GI », « IGIT »…).
        $departements = Departement::all(['id', 'nom', 'code'])->flatMap(fn (Departement $d): array => [$this->cle($d->nom) => $d, $this->cle($d->code) => $d]);
        $instituts = Institut::all(['id', 'nom', 'code'])->flatMap(fn (Institut $i): array => [$this->cle($i->nom) => $i, $this->cle($i->code) => $i]);
        $filieres = Filiere::all(['id', 'departement_id', 'nom'])->keyBy(fn (Filiere $f): string => $f->departement_id.'|'.$this->cle($f->nom));
        $classes = Classe::with('filiere:id,nom')->get(['id', 'departement_id', 'filiere_id', 'nom']);

        $vusIne = [];
        $vusEmail = [];
        $resultat = [];
        $departementsACreer = [];
        $filieresACreer = [];
        $classesACreer = [];
        $institutsACreer = [];

        foreach ($lignes as $ligne) {
            $ine = mb_strtoupper(trim($ligne['ine']));
            $email = mb_strtolower(trim($ligne['email']));
            $ligne = [...$ligne, 'ine' => $ine, 'email' => $email];
            [$statut, $message] = $this->statut($ligne, $vusIne, $vusEmail, $existantsParIne, $existantsParEmail);

            $cleDepartement = $this->cle($ligne['departement']);
            $departement = $departements->get($cleDepartement);
            if ($statut === self::NOUVEAU) {

                // Une classe n'est unique que dans sa filière : sans filière, elle doit être reconnue sans ambiguïté.
                if ($ligne['classe'] !== '' && $ligne['filiere'] === '') {
                    $memes = $departement === null ? collect() : $classes->filter(fn (Classe $c): bool => $c->departement_id === $departement->id && $this->cle($c->nom) === $this->cle($ligne['classe']));
                    if ($memes->count() === 1) {
                        $ligne['filiere'] = (string) $memes->first()?->filiere->nom;
                    } else {
                        $statut = self::INVALIDE;
                        $message = $memes->count() > 1
                            ? 'Classe « '.$ligne['classe'].' » ambiguë : plusieurs filières en ont une. Précisez la filière.'
                            : 'Filière manquante : indiquez la filière de la classe « '.$ligne['classe'].' ».';
                    }
                }
            }

            if ($statut === self::NOUVEAU) {
                $vusIne[$ine] = true;
                $vusEmail[$email] = true;
                if ($departement === null) {
                    $departementsACreer[$cleDepartement] = $ligne['departement'];
                }
                if ($ligne['institut'] !== '' && ! $instituts->has($this->cle($ligne['institut']))) {
                    $institutsACreer[$this->cle($ligne['institut'])] = $ligne['institut'];
                }
                if ($ligne['filiere'] !== '') {
                    $filiere = $departement !== null ? $filieres->get($departement->id.'|'.$this->cle($ligne['filiere'])) : null;
                    if ($filiere === null) {
                        $filieresACreer[$cleDepartement.'|'.$this->cle($ligne['filiere'])] = ['departement' => $ligne['departement'], 'filiere' => $ligne['filiere']];
                    }
                    $existe = $filiere !== null && $classes->contains(fn (Classe $c): bool => $c->filiere_id === $filiere->id && $this->cle($c->nom) === $this->cle($ligne['classe']));
                    if ($ligne['classe'] !== '' && ! $existe) {
                        $classesACreer[$cleDepartement.'|'.$this->cle($ligne['filiere']).'|'.$this->cle($ligne['classe'])] = ['departement' => $ligne['departement'], 'filiere' => $ligne['filiere'], 'classe' => $ligne['classe']];
                    }
                }
            }

            $resultat[] = [...$ligne, 'statut' => $statut, 'message' => $message];
        }

        $compte = fn (string $statut): int => count(array_filter($resultat, fn ($l) => $l['statut'] === $statut));

        return [
            'lignes' => $resultat,
            'resume' => [
                'total' => count($resultat),
                'nouveaux' => $compte(self::NOUVEAU),
                'deja_presents' => $compte(self::DEJA_PRESENT),
                'doublons' => $compte(self::DOUBLON),
                'conflits' => $compte(self::CONFLIT),
                'invalides' => $compte(self::INVALIDE),
                'instituts_a_creer' => array_values($institutsACreer),
                'departements_a_creer' => array_values($departementsACreer),
                'filieres_a_creer' => array_values($filieresACreer),
                'classes_a_creer' => array_values($classesACreer),
            ],
        ];
    }

    /**
     * @param  array{ligne: int, institut: string, departement: string, filiere: string, classe: string, ine: string, email: string}  $ligne
     * @param  array<string, bool>  $vusIne
     * @param  array<string, bool>  $vusEmail
     * @param  Collection<string, EtudiantAutorise>  $parIne
     * @param  Collection<string, EtudiantAutorise>  $parEmail
     * @return array{0: string, 1: string|null}
     */
    private function statut(array $ligne, array $vusIne, array $vusEmail, $parIne, $parEmail): array
    {
        $manquants = array_keys(array_filter(['département' => $ligne['departement'], 'INE' => $ligne['ine'], 'e-mail' => $ligne['email']], fn ($v) => $v === ''));
        if ($manquants !== []) {
            return [self::INVALIDE, 'Champ(s) manquant(s) : '.implode(', ', $manquants).'.'];
        }
        if (! preg_match(self::MOTIF_INE, $ligne['ine'])) {
            return [self::INVALIDE, 'INE invalide : lettres et chiffres uniquement, 6 à 30 caractères.'];
        }
        if (filter_var($ligne['email'], FILTER_VALIDATE_EMAIL) === false) {
            return [self::INVALIDE, 'Adresse e-mail invalide.'];
        }
        if (isset($vusIne[$ligne['ine']]) || isset($vusEmail[$ligne['email']])) {
            return [self::DOUBLON, 'Cet INE ou cette adresse apparaît plusieurs fois dans le fichier.'];
        }

        $memeIne = $parIne->get($ligne['ine']);
        $memeEmail = $parEmail->get($ligne['email']);
        if ($memeIne !== null && $memeIne->email === $ligne['email']) {
            return [self::DEJA_PRESENT, 'Déjà dans la liste officielle.'];
        }
        if ($memeIne !== null) {
            return [self::CONFLIT, 'Cet INE est déjà associé à l\'adresse '.$memeIne->email.'.'];
        }
        if ($memeEmail !== null) {
            return [self::CONFLIT, 'Cette adresse est déjà associée à l\'INE '.$memeEmail->ine.'.'];
        }

        return [self::NOUVEAU, null];
    }

    /** Clé de comparaison insensible à la casse, aux accents et aux espaces multiples. */
    public function cle(string $nom): string
    {
        return Str::lower(Str::ascii((string) preg_replace('/\s+/', ' ', trim($nom))));
    }
}
