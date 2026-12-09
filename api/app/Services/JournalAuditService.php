<?php

namespace App\Services;

use App\Contracts\Libellable;
use App\Enums\ActionAudit;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Point d'entrée unique pour écrire dans le journal d'audit.
 * Les libellés (acteur, objet) sont figés au moment de l'action pour rester lisibles.
 */
class JournalAuditService
{
    /** Clés jamais enregistrées dans les instantanés avant/après. */
    private const CLES_SENSIBLES = [
        'password', 'remember_token', 'token', 'current_password', 'password_confirmation',
        'mot_de_passe_par_defaut',
    ];

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $avant
     * @param  array<string, mixed>|null  $apres
     */
    public function enregistrer(
        ActionAudit $action,
        ?Utilisateur $acteur = null,
        ?Model $sujet = null,
        ?string $sujetLibelle = null,
        ?array $avant = null,
        ?array $apres = null,
    ): JournalAudit {
        return JournalAudit::create([
            'utilisateur_id' => $acteur?->id,
            'acteur_libelle' => $acteur?->nom_complet,
            'acteur_profil' => $acteur?->type_profil->value,
            'action' => $action,
            'sujet_type' => $sujet ? class_basename($sujet) : null,
            'sujet_id' => $sujet ? (string) $sujet->getKey() : null,
            'sujet_libelle' => $sujetLibelle ?? ($sujet instanceof Libellable ? $sujet->libelleAudit() : null),
            'avant' => $this->filtrer($avant),
            'apres' => $this->filtrer($apres),
            'ip' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 500, ''),
        ]);
    }

    /**
     * Enregistre une modification en ne gardant que les champs réellement changés.
     *
     * @param  array<string, mixed>  $avant
     */
    public function modification(ActionAudit $action, ?Utilisateur $acteur, Model $sujet, array $avant): ?JournalAudit
    {
        $apres = array_intersect_key($sujet->only(array_keys($avant)), $avant);
        $changes = array_keys(array_filter($apres, fn ($valeur, $cle) => $this->normaliser($valeur) !== $this->normaliser($avant[$cle]), ARRAY_FILTER_USE_BOTH));

        if ($changes === []) {
            return null;
        }

        return $this->enregistrer(
            $action,
            $acteur,
            $sujet,
            avant: array_map(fn ($v) => $this->normaliser($v), array_intersect_key($avant, array_flip($changes))),
            apres: array_map(fn ($v) => $this->normaliser($v), array_intersect_key($apres, array_flip($changes))),
        );
    }

    private function normaliser(mixed $valeur): mixed
    {
        return match (true) {
            $valeur instanceof \BackedEnum => $valeur->value,
            $valeur instanceof \DateTimeInterface => $valeur->format('Y-m-d'),
            default => $valeur,
        };
    }

    /**
     * @param  array<string, mixed>|null  $donnees
     * @return array<string, mixed>|null
     */
    private function filtrer(?array $donnees): ?array
    {
        if ($donnees === null) {
            return null;
        }

        return array_diff_key($donnees, array_flip(self::CLES_SENSIBLES));
    }
}
