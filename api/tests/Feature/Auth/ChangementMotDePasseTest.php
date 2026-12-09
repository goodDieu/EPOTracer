<?php

namespace Tests\Feature\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChangementMotDePasseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Route protégée factice pour vérifier le blocage tant que le mot de passe n'est pas changé.
        Route::middleware(['api', 'auth:sanctum', 'password.changed'])
            ->get('/api/v1/test-route-protegee', fn () => response()->json(['ok' => true]));
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function changer(string $actuel, string $nouveau, ?string $confirmation = null): TestResponse
    {
        return $this->putJson('/api/v1/me/password', [
            'current_password' => $actuel,
            'password' => $nouveau,
            'password_confirmation' => $confirmation ?? $nouveau,
        ]);
    }

    public function test_le_changement_leve_l_obligation_et_est_journalise(): void
    {
        $utilisateur = Utilisateur::factory()->doitChangerMotDePasse()->create();
        $this->connecter($utilisateur);

        $this->getJson('/api/v1/test-route-protegee')
            ->assertForbidden()
            ->assertJsonPath('code', 'CHANGEMENT_MOT_DE_PASSE_REQUIS');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.doit_changer_mot_de_passe', true);

        $this->changer(self::MOT_DE_PASSE, 'Nouveau-Secret-2026!')
            ->assertOk()
            ->assertJsonPath('data.doit_changer_mot_de_passe', false);

        $this->assertTrue(Hash::check('Nouveau-Secret-2026!', (string) $utilisateur->fresh()?->password));
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::ChangementMotDePasse->value, 'utilisateur_id' => $utilisateur->id]);
        $this->getJson('/api/v1/test-route-protegee')->assertOk();
    }

    public function test_un_mot_de_passe_provisoire_expire_bloque_la_connexion(): void
    {
        $utilisateur = Utilisateur::factory()->doitChangerMotDePasse()->create(['mot_de_passe_expire_le' => now()->subDay()]);

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertForbidden()
            ->assertJsonPath('code', 'MOT_DE_PASSE_PAR_DEFAUT_EXPIRE');

        $this->assertGuest('web');
    }

    public function test_un_mot_de_passe_provisoire_valide_permet_de_se_connecter_pour_le_changer(): void
    {
        $utilisateur = Utilisateur::factory()->doitChangerMotDePasse()->create(['mot_de_passe_expire_le' => now()->addDays(3)]);

        $this->connecter($utilisateur)
            ->getJson('/api/v1/test-route-protegee')
            ->assertForbidden()
            ->assertJsonPath('code', 'CHANGEMENT_MOT_DE_PASSE_REQUIS');
    }

    public function test_le_mot_de_passe_actuel_doit_etre_correct(): void
    {
        $this->connecter(Utilisateur::factory()->create());

        $this->changer('mauvais-actuel', 'Nouveau-Secret-2026!')
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');
    }

    public function test_le_nouveau_mot_de_passe_doit_differer_et_etre_robuste(): void
    {
        $this->connecter(Utilisateur::factory()->create());

        $this->changer(self::MOT_DE_PASSE, self::MOT_DE_PASSE)->assertStatus(422)->assertJsonValidationErrors('password');
        $this->changer(self::MOT_DE_PASSE, 'faible')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->changer(self::MOT_DE_PASSE, 'Nouveau-Secret-2026!', 'Autre-Secret-2026!')
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_le_changement_exige_une_session(): void
    {
        $this->changer(self::MOT_DE_PASSE, 'Nouveau-Secret-2026!')->assertUnauthorized();
    }
}
