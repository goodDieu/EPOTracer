<?php

namespace Tests\Feature;

use App\Enums\ActionAudit;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class SecuriteTest extends TestCase
{
    public function test_les_en_tetes_de_securite_sont_presents(): void
    {
        $this->getJson('/api/v1/me')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_le_cookie_csrf_est_distribue_avec_cors_credentials(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN')
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    public function test_le_journal_d_audit_est_en_ajout_seul(): void
    {
        $entree = JournalAudit::create(['action' => ActionAudit::Connexion]);

        try {
            $entree->update(['acteur_libelle' => 'modifié']);
            $this->fail('La modification aurait dû être refusée.');
        } catch (LogicException) {
        }

        try {
            $entree->delete();
            $this->fail('La suppression aurait dû être refusée.');
        } catch (LogicException) {
        }

        $this->expectException(QueryException::class);
        DB::table('journal_audit')->where('id', $entree->id)->update(['acteur_libelle' => 'modifié']);
    }

    public function test_le_journal_ne_stocke_jamais_de_secret(): void
    {
        $utilisateur = Utilisateur::factory()->create();

        app(JournalAuditService::class)->enregistrer(
            ActionAudit::ChangementMotDePasse,
            $utilisateur,
            $utilisateur,
            avant: ['password' => 'secret', 'statut' => 'ACTIF'],
        );

        $this->assertSame(['statut' => 'ACTIF'], JournalAudit::latest('id')->first()?->avant);
    }

    public function test_l_email_est_stocke_en_minuscules(): void
    {
        $utilisateur = Utilisateur::factory()->create(['email' => '  Awa.Traore@Exemple.BF ']);

        $this->assertSame('awa.traore@exemple.bf', $utilisateur->email);
    }
}
