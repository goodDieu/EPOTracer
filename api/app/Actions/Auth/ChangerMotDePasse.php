<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;

class ChangerMotDePasse
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function __invoke(Utilisateur $utilisateur, #[\SensitiveParameter] string $nouveau): Utilisateur
    {
        $utilisateur->forceFill([
            'password' => $nouveau,
            'doit_changer_mot_de_passe' => false,
            'mot_de_passe_expire_le' => null,
        ])->save();

        request()->session()->regenerate();

        $this->journal->enregistrer(ActionAudit::ChangementMotDePasse, $utilisateur, $utilisateur);

        return $utilisateur;
    }
}
