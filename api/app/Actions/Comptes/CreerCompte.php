<?php

namespace App\Actions\Comptes;

use App\Enums\ActionAudit;
use App\Enums\CodeErreur;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Exceptions\ApiException;
use App\Models\Utilisateur;
use App\Notifications\InvitationCompte;
use App\Services\JournalAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Création d'un compte par l'administration : mot de passe provisoire (celui de l'admin par défaut),
 * changement imposé à la première connexion, expiration du provisoire au bout de 7 jours.
 */
class CreerCompte
{
    public const JOURS_VALIDITE_PROVISOIRE = 7;

    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function __invoke(array $donnees, Utilisateur $admin): Utilisateur
    {
        $hachage = $this->hachageProvisoire($donnees['password'] ?? null, $admin);
        $profil = TypeProfil::from((string) $donnees['type_profil']);

        $compte = DB::transaction(function () use ($donnees, $profil, $hachage, $admin): Utilisateur {
            $compte = new Utilisateur;
            $compte->forceFill([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'],
                'email' => $donnees['email'],
                'telephone' => $donnees['telephone'] ?? null,
                'type_profil' => $profil,
                'statut' => StatutCompte::Actif,
                'email_verified_at' => now(),
                'doit_changer_mot_de_passe' => true,
                'mot_de_passe_expire_le' => now()->addDays(self::JOURS_VALIDITE_PROVISOIRE),
            ]);
            // Le hachage est déjà calculé : il est copié tel quel, sans repasser par le cast « hashed ».
            $compte->setRawAttributes([...$compte->getAttributes(), 'password' => $hachage]);
            $compte->save();

            ProfilCompte::enregistrer($compte, $donnees);

            $this->journal->enregistrer(ActionAudit::CreationCompte, $admin, $compte, apres: [
                'type_profil' => $profil->value,
                'email' => $compte->email,
            ]);

            return $compte;
        });

        $compte->notify(new InvitationCompte);

        return $compte;
    }

    private function hachageProvisoire(mixed $motDePasse, Utilisateur $admin): string
    {
        if (is_string($motDePasse) && $motDePasse !== '') {
            return Hash::make($motDePasse);
        }

        $parDefaut = $admin->administrateur?->mot_de_passe_par_defaut;
        if ($parDefaut === null) {
            throw new ApiException(
                'Définissez d\'abord votre mot de passe par défaut dans votre profil, ou saisissez un mot de passe provisoire.',
                CodeErreur::MotDePasseParDefautAbsent,
                422,
            );
        }

        return $parDefaut;
    }
}
