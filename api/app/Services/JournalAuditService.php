<?php

namespace App\Services;

use App\Enums\ActionAudit;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Point d'entrée unique pour écrire dans le journal d'audit.
 */
class JournalAuditService
{
    /** Clés jamais enregistrées dans les instantanés avant/après. */
    private const CLES_SENSIBLES = ['password', 'remember_token', 'token', 'current_password', 'password_confirmation'];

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
            'action' => $action,
            'sujet_type' => $sujet ? class_basename($sujet) : null,
            'sujet_id' => $sujet ? (string) $sujet->getKey() : null,
            'sujet_libelle' => $sujetLibelle ?? ($sujet instanceof Utilisateur ? $sujet->nom_complet : null),
            'avant' => $this->filtrer($avant),
            'apres' => $this->filtrer($apres),
            'ip' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 500, ''),
        ]);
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
