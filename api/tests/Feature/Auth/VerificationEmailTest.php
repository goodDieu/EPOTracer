<?php

namespace Tests\Feature\Auth;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Models\Utilisateur;
use App\Notifications\VerificationAdresseEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class VerificationEmailTest extends TestCase
{
    private function lien(Utilisateur $utilisateur, ?string $hash = null, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('v1.auth.verify-email', now()->addMinutes($minutes), [
            'id' => $utilisateur->id,
            'hash' => $hash ?? sha1($utilisateur->email),
        ]);
    }

    public function test_le_lien_confirme_l_adresse_et_met_le_compte_en_attente_d_activation(): void
    {
        $utilisateur = Utilisateur::factory()->nonConfirme()->create();

        $this->getJson($this->lien($utilisateur))
            ->assertOk()
            ->assertJsonPath('statut', 'EN_ATTENTE_ACTIVATION');

        $utilisateur->refresh();
        $this->assertTrue($utilisateur->hasVerifiedEmail());
        $this->assertSame(StatutCompte::EnAttenteActivation, $utilisateur->statut);
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::ConfirmationEmail->value, 'sujet_id' => $utilisateur->id]);
    }

    public function test_un_navigateur_est_redirige_vers_la_spa(): void
    {
        $utilisateur = Utilisateur::factory()->nonConfirme()->create();

        $this->withHeaders(['Accept' => 'text/html'])
            ->get($this->lien($utilisateur))
            ->assertRedirect('http://localhost:5173/email-confirme?statut=en-attente-activation');
    }

    public function test_un_lien_expire_redirige_le_navigateur_vers_la_page_d_erreur(): void
    {
        $utilisateur = Utilisateur::factory()->nonConfirme()->create();
        $lien = $this->lien($utilisateur, minutes: 1);
        $this->travel(5)->minutes();

        $this->withHeaders(['Accept' => 'text/html'])
            ->get($lien)
            ->assertRedirect('http://localhost:5173/email-confirme?statut=invalide');
    }

    public function test_un_hash_invalide_est_refuse(): void
    {
        $utilisateur = Utilisateur::factory()->nonConfirme()->create();

        $this->getJson($this->lien($utilisateur, sha1('autre@exemple.bf')))
            ->assertForbidden()
            ->assertJsonPath('code', 'LIEN_INVALIDE');

        $this->assertFalse($utilisateur->fresh()?->hasVerifiedEmail());
    }

    public function test_une_signature_alteree_est_refusee(): void
    {
        $utilisateur = Utilisateur::factory()->nonConfirme()->create();

        $this->getJson($this->lien($utilisateur).'x')
            ->assertForbidden()
            ->assertJsonPath('code', 'LIEN_INVALIDE');
    }

    public function test_le_renvoi_envoie_un_nouveau_lien_signe(): void
    {
        Notification::fake();
        $utilisateur = Utilisateur::factory()->nonConfirme()->create();

        $this->postJson('/api/v1/auth/email/resend', ['email' => $utilisateur->email])->assertOk();

        Notification::assertSentTo($utilisateur, VerificationAdresseEmail::class, function (VerificationAdresseEmail $n) use ($utilisateur): bool {
            $url = $n->url($utilisateur);

            return str_contains($url, '/api/v1/auth/verify-email/'.$utilisateur->id) && str_contains($url, 'signature=');
        });
    }

    public function test_le_renvoi_ne_revele_pas_l_existence_du_compte(): void
    {
        Notification::fake();
        $verifie = Utilisateur::factory()->create();

        $this->postJson('/api/v1/auth/email/resend', ['email' => 'inconnu@exemple.bf'])->assertOk();
        $this->postJson('/api/v1/auth/email/resend', ['email' => $verifie->email])->assertOk();
        $this->postJson('/api/v1/auth/email/resend', [])->assertStatus(422);

        Notification::assertNothingSent();
    }
}
