<?php

namespace Tests\Feature\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use App\Notifications\ReinitialisationMotDePasse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class MotDePasseOublieTest extends TestCase
{
    public function test_un_lien_vers_la_spa_est_envoye(): void
    {
        Notification::fake();
        $utilisateur = Utilisateur::factory()->create();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => strtoupper($utilisateur->email)])
            ->assertOk()
            ->assertJsonStructure(['message']);

        Notification::assertSentTo($utilisateur, ReinitialisationMotDePasse::class, function (ReinitialisationMotDePasse $notification) use ($utilisateur): bool {
            return str_starts_with($notification->url($utilisateur), 'http://localhost:5173/reinitialiser-mot-de-passe?token=')
                && str_contains((string) $notification->toMail($utilisateur)->subject, 'Réinitialisation');
        });
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::DemandeReinitialisation->value, 'sujet_id' => $utilisateur->id]);
    }

    public function test_une_adresse_inconnue_recoit_la_meme_reponse(): void
    {
        Notification::fake();
        $utilisateur = Utilisateur::factory()->create();

        $connue = $this->postJson('/api/v1/auth/forgot-password', ['email' => $utilisateur->email])->json('message');
        $inconnue = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu@exemple.bf'])
            ->assertOk()
            ->json('message');

        $this->assertSame($connue, $inconnue);
        Notification::assertSentTimes(ReinitialisationMotDePasse::class, 1);
    }

    public function test_le_journal_du_serveur_dit_pourquoi_rien_n_est_parti_sans_reveler_l_adresse(): void
    {
        Notification::fake();
        $journal = Log::spy();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu.total@exemple.bf'])->assertOk();
        $journal->shouldHaveReceived('info')->withArgs(fn (string $m): bool => str_contains($m, 'aucun compte avec cette adresse') && ! str_contains($m, 'inconnu.total'))->once();

        $utilisateur = Utilisateur::factory()->create();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $utilisateur->email])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $utilisateur->email])->assertOk();
        $journal->shouldHaveReceived('info')->withArgs(fn (string $m): bool => str_contains($m, 'moins d\'une minute'))->once();
    }

    public function test_l_adresse_est_obligatoire(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_la_reinitialisation_change_le_mot_de_passe(): void
    {
        $utilisateur = Utilisateur::factory()->doitChangerMotDePasse()->create();
        $token = Password::broker()->createToken($utilisateur);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $utilisateur->email,
            'token' => $token,
            'password' => 'Nouveau-Secret-2026!',
            'password_confirmation' => 'Nouveau-Secret-2026!',
        ])->assertOk();

        $this->assertFalse($utilisateur->fresh()?->doit_changer_mot_de_passe);
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::ReinitialisationMotDePasse->value, 'sujet_id' => $utilisateur->id]);

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => 'Nouveau-Secret-2026!'])
            ->assertOk();
    }

    public function test_un_jeton_invalide_est_refuse(): void
    {
        $utilisateur = Utilisateur::factory()->create();

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $utilisateur->email,
            'token' => 'jeton-invente',
            'password' => 'Nouveau-Secret-2026!',
            'password_confirmation' => 'Nouveau-Secret-2026!',
        ])->assertStatus(422)->assertJsonPath('code', 'JETON_INVALIDE');
    }

    public function test_un_mot_de_passe_faible_est_refuse(): void
    {
        $utilisateur = Utilisateur::factory()->create();
        $token = Password::broker()->createToken($utilisateur);

        foreach (['court1!', 'sanssymboleniChiffres', 'SansSymbole2026'] as $faible) {
            $this->postJson('/api/v1/auth/reset-password', [
                'email' => $utilisateur->email,
                'token' => $token,
                'password' => $faible,
                'password_confirmation' => $faible,
            ])->assertStatus(422)->assertJsonValidationErrors('password');
        }
    }
}
