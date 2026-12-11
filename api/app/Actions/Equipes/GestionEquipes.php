<?php

namespace App\Actions\Equipes;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\RoleEquipe;
use App\Enums\StatutCompte;
use App\Enums\StatutEquipe;
use App\Enums\StatutMembre;
use App\Enums\TypeProfil;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use App\Models\AnneeAcademique;
use App\Models\Equipe;
use App\Models\MembreEquipe;
use App\Models\RegleDepartement;
use App\Models\Utilisateur;
use App\Notifications\EquipeDissoute;
use App\Notifications\InvitationEquipeRecue;
use App\Notifications\NouveauChefEquipe;
use App\Notifications\ReponseInvitationEquipe;
use App\Notifications\RetraitEquipe;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;

/**
 * Règles métier des équipes (reprises de la v1) :
 * année universitaire ouverte, étudiants de la même classe, une seule équipe par étudiant et par année,
 * taille maximale fixée par le département pour le type de projet.
 */
class GestionEquipes
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function creer(Utilisateur $etudiant, string $nom, TypeProjet $type): Equipe
    {
        $profil = $etudiant->etudiant;
        if ($profil?->classe_id === null || $profil->departement_id === null) {
            throw $this->conflit('Complétez votre rattachement (département, filière puis classe) dans votre profil avant de créer une équipe.');
        }
        $annee = $this->anneeOuverte();

        return DB::transaction(function () use ($etudiant, $profil, $annee, $nom, $type): Equipe {
            $this->verrouillerEtudiant($etudiant, $annee);
            $this->verifierSansEquipe($etudiant, $annee, 'Vous faites déjà partie d\'une équipe pour cette année.');
            $this->verifierNomLibre($nom, (string) $profil->departement_id, $annee->id);

            $equipe = Equipe::create([
                'annee_id' => $annee->id,
                'departement_id' => $profil->departement_id,
                'classe_id' => $profil->classe_id,
                'nom' => trim($nom),
                'type_projet' => $type,
                'statut' => StatutEquipe::Active,
            ]);
            MembreEquipe::create([
                'equipe_id' => $equipe->id,
                'etudiant_id' => $etudiant->id,
                'annee_id' => $annee->id,
                'statut' => StatutMembre::Acceptee,
                'role' => RoleEquipe::Chef,
            ]);
            // Les invitations en attente vers d'autres équipes deviennent sans objet.
            $this->annulerAutresInvitations($etudiant, $annee->id, null);

            $this->journal->enregistrer(ActionAudit::CreationEquipe, $etudiant, $equipe, apres: ['nom' => $equipe->nom, 'type_projet' => $type->value]);

            return $equipe;
        });
    }

    public function renommer(Equipe $equipe, string $nom, Utilisateur $chef): Equipe
    {
        $this->verifierModifiable($equipe, false);
        $avant = ['nom' => $equipe->nom];
        $this->verifierNomLibre($nom, $equipe->departement_id, $equipe->annee_id, $equipe->id);
        $equipe->forceFill(['nom' => trim($nom)])->save();
        $this->journal->enregistrer(ActionAudit::ModificationEquipe, $chef, $equipe, avant: $avant, apres: ['nom' => $equipe->nom]);

        return $equipe;
    }

    public function dissoudre(Equipe $equipe, Utilisateur $chef): void
    {
        $this->verifierModifiable($equipe);

        $membres = DB::transaction(function () use ($equipe, $chef) {
            $membres = $equipe->membres()->with('etudiant')->where('etudiant_id', '!=', $chef->id)->get();
            MembreEquipe::where('equipe_id', $equipe->id)->where('statut', StatutMembre::Acceptee)->update(['statut' => StatutMembre::Retiree, 'repondu_le' => now()]);
            MembreEquipe::where('equipe_id', $equipe->id)->where('statut', StatutMembre::EnAttente)->update(['statut' => StatutMembre::Annulee, 'repondu_le' => now()]);
            $equipe->forceFill(['statut' => StatutEquipe::Dissoute, 'dissoute_le' => now()])->save();
            $this->journal->enregistrer(ActionAudit::DissolutionEquipe, $chef, $equipe);

            return $membres;
        });

        foreach ($membres as $membre) {
            $membre->etudiant->notify(new EquipeDissoute($equipe));
        }
    }

    public function inviter(Equipe $equipe, string $etudiantId, Utilisateur $chef): MembreEquipe
    {
        $this->verifierModifiable($equipe);
        $invite = Utilisateur::with('etudiant')->find($etudiantId);

        if ($invite === null || $invite->type_profil !== TypeProfil::Etudiant || $invite->statut !== StatutCompte::Actif) {
            throw new ApiException('Choisissez un étudiant dont le compte est actif.', CodeErreur::Validation, 422);
        }
        if ($equipe->classe_id === null || $invite->etudiant?->classe_id !== $equipe->classe_id) {
            throw new ApiException('Seuls les étudiants de votre classe peuvent rejoindre cette équipe.', CodeErreur::Validation, 422);
        }

        $annee = $equipe->annee;
        $membre = DB::transaction(function () use ($equipe, $invite, $chef, $annee): MembreEquipe {
            Equipe::whereKey($equipe->id)->lockForUpdate()->first();
            $this->verifierSansEquipe($invite, $annee, $invite->nom_complet.' fait déjà partie d\'une équipe cette année.');
            if (MembreEquipe::where('equipe_id', $equipe->id)->where('etudiant_id', $invite->id)->where('statut', StatutMembre::EnAttente)->exists()) {
                throw $this->conflit($invite->nom_complet.' a déjà une invitation en attente pour cette équipe.');
            }
            $this->verifierPlace($equipe, true);

            $membre = MembreEquipe::create([
                'equipe_id' => $equipe->id,
                'etudiant_id' => $invite->id,
                'annee_id' => $equipe->annee_id,
                'statut' => StatutMembre::EnAttente,
                'invite_par_id' => $chef->id,
            ]);
            $this->journal->enregistrer(ActionAudit::InvitationEquipe, $chef, $equipe, apres: ['invite' => $invite->nom_complet]);

            return $membre;
        });

        $invite->notify(new InvitationEquipeRecue($equipe, $chef));

        return $membre;
    }

    public function annulerInvitation(MembreEquipe $invitation, Utilisateur $chef): void
    {
        if ($invitation->statut !== StatutMembre::EnAttente) {
            throw $this->conflit('Cette invitation a déjà reçu une réponse.');
        }
        $invitation->forceFill(['statut' => StatutMembre::Annulee, 'repondu_le' => now()])->save();
        $this->journal->enregistrer(ActionAudit::AnnulationInvitation, $chef, $invitation->equipe, avant: ['invite' => $invitation->etudiant->nom_complet]);
    }

    public function repondre(MembreEquipe $invitation, bool $accepter, Utilisateur $etudiant): MembreEquipe
    {
        if ($invitation->statut !== StatutMembre::EnAttente) {
            throw $this->conflit('Cette invitation a déjà été traitée.');
        }
        $equipe = $invitation->equipe;
        if (! $equipe->estActive()) {
            throw $this->conflit('Cette équipe n\'existe plus.');
        }

        DB::transaction(function () use ($invitation, $accepter, $etudiant, $equipe): void {
            if ($accepter) {
                $annee = $equipe->annee;
                $this->verrouillerEtudiant($etudiant, $annee);
                Equipe::whereKey($equipe->id)->lockForUpdate()->first();
                $this->verifierSansEquipe($etudiant, $annee, 'Vous faites déjà partie d\'une équipe pour cette année.');
                if ($etudiant->etudiant?->classe_id !== $equipe->classe_id) {
                    throw $this->conflit('Cette invitation ne correspond plus à votre classe.');
                }
                $this->verifierPlace($equipe, false);
            }

            $invitation->forceFill([
                'statut' => $accepter ? StatutMembre::Acceptee : StatutMembre::Refusee,
                'role' => $accepter ? RoleEquipe::Membre : null,
                'repondu_le' => now(),
            ])->save();

            if ($accepter) {
                $this->annulerAutresInvitations($etudiant, $invitation->annee_id, $invitation->id);
            }
            $this->journal->enregistrer($accepter ? ActionAudit::AcceptationInvitation : ActionAudit::RefusInvitation, $etudiant, $equipe);
        });

        $chef = $equipe->chef?->etudiant;
        $chef?->notify(new ReponseInvitationEquipe($equipe, $etudiant, $accepter));

        return $invitation;
    }

    public function retirer(MembreEquipe $membre, Utilisateur $chef): void
    {
        $equipe = $membre->equipe;
        $this->verifierModifiable($equipe);
        if ($membre->statut !== StatutMembre::Acceptee) {
            throw $this->conflit('Cette personne ne fait pas partie de l\'équipe.');
        }
        if ($membre->role === RoleEquipe::Chef) {
            throw $this->conflit('Le chef d\'équipe ne peut pas se retirer : désignez d\'abord un autre chef.');
        }

        $membre->forceFill(['statut' => StatutMembre::Retiree, 'role' => null, 'repondu_le' => now()])->save();
        $this->journal->enregistrer(ActionAudit::RetraitMembre, $chef, $equipe, avant: ['membre' => $membre->etudiant->nom_complet]);
        $membre->etudiant->notify(new RetraitEquipe($equipe));
    }

    public function quitter(Equipe $equipe, Utilisateur $etudiant): void
    {
        $this->verifierModifiable($equipe);
        $membre = $equipe->membres()->where('etudiant_id', $etudiant->id)->first();
        if ($membre === null) {
            throw $this->conflit('Vous ne faites pas partie de cette équipe.');
        }
        if ($membre->role === RoleEquipe::Chef) {
            throw $this->conflit('Le chef d\'équipe ne peut pas quitter l\'équipe : désignez d\'abord un autre chef, ou dissolvez l\'équipe.');
        }

        $membre->forceFill(['statut' => StatutMembre::Retiree, 'role' => null, 'repondu_le' => now()])->save();
        $this->journal->enregistrer(ActionAudit::DepartEquipe, $etudiant, $equipe);
    }

    public function designerChef(Equipe $equipe, string $membreId, Utilisateur $chef): Equipe
    {
        $this->verifierModifiable($equipe, false);
        $nouveau = $equipe->membres()->with('etudiant')->whereKey($membreId)->first();
        if ($nouveau === null) {
            throw new ApiException('Choisissez un membre de l\'équipe.', CodeErreur::Validation, 422);
        }
        if ($nouveau->role === RoleEquipe::Chef) {
            return $equipe;
        }

        DB::transaction(function () use ($equipe, $nouveau, $chef): void {
            MembreEquipe::where('equipe_id', $equipe->id)->where('role', RoleEquipe::Chef)->where('statut', StatutMembre::Acceptee)->update(['role' => RoleEquipe::Membre]);
            $nouveau->forceFill(['role' => RoleEquipe::Chef])->save();
            $this->journal->enregistrer(ActionAudit::DesignationChefEquipe, $chef, $equipe,
                avant: ['chef' => $chef->nom_complet], apres: ['chef' => $nouveau->etudiant->nom_complet]);
        });

        $nouveau->etudiant->notify(new NouveauChefEquipe($equipe));

        return $equipe;
    }

    private function anneeOuverte(): AnneeAcademique
    {
        return AnneeAcademique::ouverte() ?? throw $this->conflit('Aucune année universitaire n\'est ouverte : les équipes ne peuvent pas encore être formées.');
    }

    private function verifierModifiable(Equipe $equipe, bool $composition = true): void
    {
        if (! $equipe->estActive()) {
            throw $this->conflit('Cette équipe a été dissoute.');
        }
        // Une équipe qui a un projet garde ses membres (règle de la v1).
        if ($composition && $equipe->projet()->exists()) {
            throw $this->conflit('L\'équipe a déjà un projet : sa composition ne peut plus changer.');
        }
    }

    /** Verrou applicatif par étudiant et par année (évite deux équipes simultanées). */
    private function verrouillerEtudiant(Utilisateur $etudiant, AnneeAcademique $annee): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['equipe:'.$etudiant->id.':'.$annee->id]);
    }

    private function verifierSansEquipe(Utilisateur $etudiant, AnneeAcademique $annee, string $message): void
    {
        $dejaMembre = MembreEquipe::where('etudiant_id', $etudiant->id)->where('annee_id', $annee->id)->where('statut', StatutMembre::Acceptee)->exists();
        if ($dejaMembre) {
            throw $this->conflit($message);
        }
    }

    private function verifierNomLibre(string $nom, string $departementId, string $anneeId, ?string $saufId = null): void
    {
        $pris = Equipe::actives()->where('departement_id', $departementId)->where('annee_id', $anneeId)
            ->whereRaw('lower(nom) = ?', [mb_strtolower(trim($nom))])
            ->when($saufId, fn ($q) => $q->whereKeyNot($saufId))
            ->exists();
        if ($pris) {
            throw new ApiException('Une autre équipe du département porte déjà ce nom.', CodeErreur::Validation, 422, ['errors' => ['nom' => ['Une autre équipe du département porte déjà ce nom.']]]);
        }
    }

    /** Membres + invitations en attente ne peuvent dépasser la taille maximale du département. */
    private function verifierPlace(Equipe $equipe, bool $compterInvitations): void
    {
        $max = RegleDepartement::tailleMax($equipe->departement_id, $equipe->type_projet);
        $occupees = $equipe->membres()->count() + ($compterInvitations ? $equipe->invitations()->count() : 0);
        if ($occupees >= $max) {
            throw $this->conflit("L'équipe est complète : {$max} membres au maximum pour ce type de projet (invitations en attente comprises).");
        }
    }

    private function annulerAutresInvitations(Utilisateur $etudiant, string $anneeId, ?string $saufId): void
    {
        MembreEquipe::where('etudiant_id', $etudiant->id)->where('annee_id', $anneeId)->where('statut', StatutMembre::EnAttente)
            ->when($saufId, fn ($q) => $q->whereKeyNot($saufId))
            ->update(['statut' => StatutMembre::Annulee, 'repondu_le' => now()]);
    }

    private function conflit(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::Conflit, 409);
    }
}
