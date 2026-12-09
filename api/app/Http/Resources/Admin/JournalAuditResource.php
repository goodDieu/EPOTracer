<?php

namespace App\Http\Resources\Admin;

use App\Enums\TypeProfil;
use App\Models\JournalAudit;
use App\Support\LibellesAudit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entrée du journal présentée comme une phrase :
 * « Administrateur · Aminata Sawadogo a activé le compte de Étudiant · Fatimata Kaboré ».
 *
 * @mixin JournalAudit
 */
class JournalAuditResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'phrase' => self::phrase($this->resource),
            'acteur' => self::acteur($this->resource),
            'action' => ['code' => $this->action->value, 'libelle' => $this->action->libelle()],
            'objet' => $this->sujet_libelle ? ['type' => $this->sujet_type, 'id' => $this->sujet_id, 'libelle' => $this->sujet_libelle] : null,
            'differences' => LibellesAudit::differences($this->avant, $this->apres),
            'date' => $this->created_at->toIso8601String(),
            'origine' => ['ip' => $this->ip, 'navigateur' => LibellesAudit::navigateur($this->user_agent)],
        ];
    }

    public static function acteur(JournalAudit $entree): string
    {
        if ($entree->acteur_libelle === null) {
            return 'Système';
        }
        $profil = $entree->acteur_profil ? TypeProfil::tryFrom($entree->acteur_profil)?->libelle() : null;

        return $profil ? "{$profil} · {$entree->acteur_libelle}" : $entree->acteur_libelle;
    }

    public static function phrase(JournalAudit $entree): string
    {
        $acteur = self::acteur($entree);
        // Sans acteur identifié (échec de connexion, activation automatique…), la phrase est tournée au passif.
        if ($entree->acteur_libelle === null && $entree->sujet_libelle !== null) {
            return match ($entree->action->value) {
                'CONNEXION_ECHOUEE' => "Échec de connexion au compte de {$entree->sujet_libelle}",
                'COMPTE_VERROUILLE' => "Le compte de {$entree->sujet_libelle} a été verrouillé temporairement",
                'ACTIVATION_AUTOMATIQUE' => "Le compte de {$entree->sujet_libelle} a été activé automatiquement (liste officielle)",
                'DEMANDE_REINITIALISATION_MOT_DE_PASSE' => "Réinitialisation du mot de passe demandée pour {$entree->sujet_libelle}",
                default => "Système {$entree->action->verbe()} {$entree->sujet_libelle}",
            };
        }

        // Actions d'équipe qui concernent une personne précise : on la nomme dans la phrase.
        $personne = $entree->apres['invite'] ?? $entree->avant['invite'] ?? $entree->avant['membre'] ?? null;
        if (is_string($personne) && $entree->sujet_libelle !== null) {
            $phrase = match ($entree->action->value) {
                'INVITATION_EQUIPE' => "a invité {$personne} dans",
                'ANNULATION_INVITATION' => "a annulé l'invitation de {$personne} dans",
                'RETRAIT_MEMBRE' => "a retiré {$personne} de",
                default => null,
            };
            if ($phrase !== null) {
                return "{$acteur} {$phrase} {$entree->sujet_libelle}";
            }
        }

        if ($entree->action->sujetImplicite() || $entree->sujet_libelle === null) {
            return "{$acteur} {$entree->action->verbe()}";
        }

        return "{$acteur} {$entree->action->verbe()} {$entree->sujet_libelle}";
    }
}
