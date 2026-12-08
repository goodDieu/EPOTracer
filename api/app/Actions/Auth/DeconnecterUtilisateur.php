<?php

namespace App\Actions\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DeconnecterUtilisateur
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function __invoke(Request $request): void
    {
        $utilisateur = $request->user();

        if ($utilisateur instanceof Utilisateur) {
            $this->journal->enregistrer(ActionAudit::Deconnexion, $utilisateur, $utilisateur);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
