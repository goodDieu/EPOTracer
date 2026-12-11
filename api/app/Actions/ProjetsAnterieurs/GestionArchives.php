<?php

namespace App\Actions\ProjetsAnterieurs;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use App\Models\Projet;
use App\Models\ProjetArchive;
use App\Models\RessourceProjet;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Support\Fichiers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Projets antérieurs archivés et ressources de la base de connaissances (archives et projets publiés). */
class GestionArchives
{
    /** Formats acceptés pour une ressource (mêmes familles que les documents de projet). */
    public const TAILLE_MAX_KO = 20480;

    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<string>  $encadrantsComptes
     */
    public function creer(array $donnees, array $encadrantsComptes, Utilisateur $auteur): ProjetArchive
    {
        $this->verifierDoublon((string) $donnees['departement_id'], (string) $donnees['annee'], (string) $donnees['titre'], null);
        $archive = DB::transaction(function () use ($donnees, $encadrantsComptes, $auteur): ProjetArchive {
            $archive = new ProjetArchive($donnees);
            $archive->forceFill(['cree_par_id' => $auteur->id, 'publie' => false])->save();
            $archive->encadrantsComptes()->sync($encadrantsComptes);

            return $archive->refresh();
        });
        $this->journal->enregistrer(ActionAudit::CreationArchive, $auteur, $archive, apres: ['annee' => $archive->annee, 'departement' => $archive->departement->nom]);

        return $archive;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<string>|null  $encadrantsComptes
     */
    public function modifier(ProjetArchive $archive, array $donnees, ?array $encadrantsComptes, Utilisateur $auteur): ProjetArchive
    {
        $this->verifierDoublon((string) ($donnees['departement_id'] ?? $archive->departement_id), (string) ($donnees['annee'] ?? $archive->annee), (string) ($donnees['titre'] ?? $archive->titre), $archive->id);
        $avant = $archive->only(array_keys($donnees));
        DB::transaction(function () use ($archive, $donnees, $encadrantsComptes): void {
            $archive->fill($donnees)->save();
            if ($encadrantsComptes !== null) {
                $archive->encadrantsComptes()->sync($encadrantsComptes);
            }
        });
        $this->journal->modification(ActionAudit::ModificationArchive, $auteur, $archive, $avant);

        return $archive;
    }

    public function publier(ProjetArchive $archive, bool $publier, Utilisateur $auteur): ProjetArchive
    {
        $archive->forceFill(['publie' => $publier, 'publie_le' => $publier ? ($archive->publie_le ?? now()) : null])->save();
        $this->journal->enregistrer($publier ? ActionAudit::PublicationArchive : ActionAudit::DepublicationArchive, $auteur, $archive);

        return $archive;
    }

    /** Mise à la corbeille (récupérable). */
    public function supprimer(ProjetArchive $archive, Utilisateur $auteur): void
    {
        $archive->delete();
        $this->journal->enregistrer(ActionAudit::SuppressionArchive, $auteur, $archive);
    }

    public function restaurer(ProjetArchive $archive, Utilisateur $auteur): ProjetArchive
    {
        $archive->restore();
        $this->journal->enregistrer(ActionAudit::RestaurationArchive, $auteur, $archive);

        return $archive;
    }

    /** Fichier privé ou lien, rattaché à une archive ou à un projet publié. */
    public function ajouterRessource(ProjetArchive|Projet $cible, string $libelle, ?UploadedFile $fichier, ?string $url, Utilisateur $auteur): RessourceProjet
    {
        $rattachement = $cible instanceof ProjetArchive ? ['archive_id' => $cible->id] : ['projet_id' => $cible->id];
        if ($fichier !== null) {
            $dossier = ($cible instanceof ProjetArchive ? 'archives/' : 'projets/').$cible->id.'/ressources';
            $chemin = $fichier->storeAs($dossier, Str::random(40).'.'.($fichier->guessExtension() ?? 'bin'), Fichiers::nomDisque());
            $ressource = RessourceProjet::create([...$rattachement, 'type' => RessourceProjet::FICHIER, 'libelle' => $libelle, 'chemin' => (string) $chemin,
                'format_mime' => (string) $fichier->getMimeType(), 'taille_octets' => (int) $fichier->getSize(), 'ajoute_par_id' => $auteur->id]);
        } else {
            $ressource = RessourceProjet::create([...$rattachement, 'type' => RessourceProjet::LIEN, 'libelle' => $libelle, 'url' => (string) $url, 'ajoute_par_id' => $auteur->id]);
        }
        $this->journal->enregistrer(ActionAudit::AjoutRessource, $auteur, $ressource, apres: ['projet' => $cible->titre, 'type' => $ressource->type]);

        return $ressource;
    }

    public function supprimerRessource(RessourceProjet $ressource, Utilisateur $auteur): void
    {
        if ($ressource->chemin !== null) {
            Fichiers::disque()->delete($ressource->chemin);
        }
        $ressource->delete();
        $this->journal->enregistrer(ActionAudit::SuppressionRessource, $auteur, $ressource);
    }

    /** Difficultés et pistes ajoutées par l'encadrement à un projet publié d'EPOTracer. */
    public function completerProjet(Projet $projet, ?string $difficultes, ?string $pistes, Utilisateur $auteur): Projet
    {
        $avant = ['difficultes_complement' => $projet->difficultes_complement, 'pistes_complement' => $projet->pistes_complement];
        $projet->forceFill(['difficultes_complement' => $difficultes, 'pistes_complement' => $pistes])->save();
        $this->journal->enregistrer(ActionAudit::ComplementProjet, $auteur, $projet, avant: $avant, apres: ['difficultes_complement' => $difficultes, 'pistes_complement' => $pistes]);

        return $projet;
    }

    /** Même titre (sans accents ni casse), même année, même département : refusé. */
    private function verifierDoublon(string $departementId, string $annee, string $titre, ?string $sauf): void
    {
        $existe = ProjetArchive::where('departement_id', $departementId)->where('annee', $annee)
            ->whereRaw('public.epo_normaliser(titre) = public.epo_normaliser(?)', [$titre])
            ->when($sauf !== null, fn ($q) => $q->whereKeyNot($sauf))->exists();
        if ($existe) {
            throw new ApiException('Ce projet existe déjà : même titre, même année et même département.', CodeErreur::Conflit, 409);
        }
    }
}
