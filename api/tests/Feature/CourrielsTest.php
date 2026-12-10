<?php

namespace Tests\Feature;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use App\Notifications\Alerte;
use App\Notifications\InscriptionEnregistree;
use App\Notifications\InvitationCompte;
use App\Notifications\MotDePasseModifie;
use App\Support\Courriels\Apercus;
use App\Support\Courriels\EssaiEnvoi;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tests\TestCase;

class CourrielsTest extends TestCase
{
    /** @return list<Email> */
    private function envoyes(): array
    {
        /** @var ArrayTransport $transport */
        $transport = app('mailer')->getSymfonyTransport();

        return array_values($transport->messages()->map(function (SentMessage $m): Email {
            $original = $m->getOriginalMessage();
            assert($original instanceof Email);

            return $original;
        })->all());
    }

    public function test_chaque_e_mail_est_personnalise_et_sans_mot_de_passe(): void
    {
        $apercus = Apercus::tous();
        $this->assertGreaterThanOrEqual(12, count($apercus));

        foreach ($apercus as $cle => ['message' => $message]) {
            $html = (string) $message->render();
            $this->assertStringStartsWith('[EPOTracer] ', (string) $message->subject, $cle);
            $this->assertMatchesRegularExpression('/Bonjour [A-Z]\w+,/u', $html, $cle);
            $this->assertStringContainsString('EPOTracer', $html, $cle);
            $this->assertStringContainsString('/preferences', $html, $cle);
            $this->assertStringContainsString('data:image/jpeg;base64,', $html, $cle);
            $this->assertStringNotContainsString(self::MOT_DE_PASSE, $html, $cle);
            $this->assertDoesNotMatchRegularExpression('/mot de passe\s*:/iu', $html, $cle);
            if ($cle !== 'inscription-enregistree') {
                $this->assertNotNull($message->actionUrl, $cle.' : chaque e-mail propose une action claire');
            }
        }
    }

    public function test_les_e_mails_partent_en_file_avec_relances(): void
    {
        $alerte = new Alerte('Titre', 'Message');
        $this->assertSame(5, $alerte->tries);
        $this->assertSame([60, 300, 900, 3600], $alerte->backoff());
        $this->assertSame(['database' => 'sync'], $alerte->viaConnections());
    }

    public function test_invitation_reellement_generee_avec_logo_texte_et_expediteur(): void
    {
        config()->set('mail.from.address', 'expediteur@exemple.bf');
        $u = Utilisateur::factory()->create(['prenom' => 'Awa', 'mot_de_passe_expire_le' => now()->addDays(7)]);

        $u->notify(new InvitationCompte);

        $messages = $this->envoyes();
        $this->assertCount(1, $messages);
        $mail = $messages[0];
        $this->assertSame($u->email, $mail->getTo()[0]->getAddress());
        $this->assertSame('[EPOTracer] Votre compte a été créé', $mail->getSubject());
        $this->assertSame('expediteur@exemple.bf', $mail->getFrom()[0]->getAddress());
        $this->assertStringContainsString('Bonjour Awa,', (string) $mail->getHtmlBody());
        $this->assertStringContainsString('cid:', (string) $mail->getHtmlBody());
        $this->assertCount(1, $mail->getAttachments(), 'Logo joint en ligne');
        $this->assertStringContainsString('Bonjour Awa,', (string) $mail->getTextBody());
        $this->assertStringContainsString('valable 7 jours', (string) $mail->getTextBody());
        $this->assertStringNotContainsString(self::MOT_DE_PASSE, (string) $mail->getHtmlBody().$mail->getTextBody());
    }

    public function test_copie_des_notifications_selon_la_preference(): void
    {
        $sans = Utilisateur::factory()->create();
        $avec = Utilisateur::factory()->create(['preferences' => ['notifications_courriel' => true]]);

        $sans->notify(new Alerte('Réunion planifiée', 'Point d\'avancement demain.', '/reunions'));
        $this->assertCount(0, $this->envoyes());
        $this->assertSame(1, $sans->notifications()->count(), 'La cloche reste alimentée');

        $avec->notify(new Alerte('Réunion planifiée', 'Point d\'avancement demain.', '/reunions'));
        $messages = $this->envoyes();
        $this->assertCount(1, $messages);
        $this->assertSame('[EPOTracer] Réunion planifiée', $messages[0]->getSubject());
        $this->assertStringContainsString('Voir mes réunions', (string) $messages[0]->getHtmlBody());
    }

    public function test_alerte_de_securite_apres_changement_de_mot_de_passe(): void
    {
        Notification::fake();
        $u = Utilisateur::factory()->create();
        $this->connecter($u);

        $this->putJson('/api/v1/me/password', ['current_password' => self::MOT_DE_PASSE, 'password' => 'Nouveau-Secret-2026!', 'password_confirmation' => 'Nouveau-Secret-2026!'])->assertOk();

        Notification::assertSentTo($u, MotDePasseModifie::class, function (MotDePasseModifie $n, array $canaux) use ($u): bool {
            $html = (string) $n->toMail($u)->render();

            return $canaux === ['mail'] && str_contains($html, 'mot-de-passe-oublie') && ! str_contains($html, 'Nouveau-Secret-2026!');
        });
    }

    public function test_inscription_en_attente_prevenue_par_e_mail(): void
    {
        Notification::fake();
        $u = Utilisateur::factory()->nonConfirme()->create();

        $this->getJson(URL::temporarySignedRoute('v1.auth.verify-email', now()->addHour(), ['id' => $u->id, 'hash' => sha1($u->email)]))->assertOk();

        $this->assertSame(StatutCompte::EnAttenteActivation, $u->refresh()->statut);
        Notification::assertSentTo($u, InscriptionEnregistree::class);
    }

    public function test_commande_de_test_avec_le_service_configure(): void
    {
        $invalide = $this->artisan('app:test-mail', ['destinataire' => 'pas-une-adresse']);
        $this->assertInstanceOf(PendingCommand::class, $invalide);
        $invalide->assertExitCode(2)->run();

        $commande = $this->artisan('app:test-mail', ['destinataire' => 'test@exemple.bf']);
        $this->assertInstanceOf(PendingCommand::class, $commande);
        $commande->expectsOutputToContain('array')->assertExitCode(0)->run();
        $messages = $this->envoyes();
        $this->assertCount(1, $messages);
        $this->assertSame('[EPOTracer] E-mail de test', $messages[0]->getSubject());
    }

    public function test_commande_de_test_explique_l_echec_sans_reveler_la_cle(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', [...config('mail.mailers.smtp'), 'host' => '127.0.0.1', 'port' => 1, 'username' => 'identifiant-secret', 'password' => 'cle-smtp-secrete', 'timeout' => 2]);

        $commande = $this->artisan('app:test-mail', ['destinataire' => 'test@exemple.bf']);
        $this->assertInstanceOf(PendingCommand::class, $commande);
        $commande->expectsOutputToContain('Échec de l\'envoi')
            ->expectsOutputToContain('Serveur injoignable')
            ->doesntExpectOutputToContain('cle-smtp-secrete')
            ->assertExitCode(1)
            ->run();
    }

    public function test_echec_definitif_journalise_sans_secret(): void
    {
        config()->set('mail.mailers.smtp.username', 'identifiant-secret');
        config()->set('mail.mailers.smtp.password', 'cle-smtp-secrete');
        $journal = Log::spy();

        (new Alerte('Titre', 'Message'))->failed(new RuntimeException('Authentification refusée pour identifiant-secret avec cle-smtp-secrete'));

        $journal->shouldHaveReceived('error')->withArgs(function (string $message, array $contexte): bool {
            return str_contains($message, 'Courriel non envoyé')
                && $contexte['notification'] === 'Alerte'
                && ! str_contains((string) json_encode($contexte), 'secret');
        })->once();
    }

    public function test_ecran_admin_de_test_reserve_trace_et_sans_secret(): void
    {
        config()->set('mail.mailers.smtp.password', 'cle-smtp-secrete');
        $this->connecter(Utilisateur::factory()->profil(TypeProfil::Enseignant)->create());
        $this->getJson('/api/v1/admin/courriel')->assertForbidden();
        $this->postJson('/api/v1/admin/courriel/test', ['destinataire' => 'test@exemple.bf'])->assertForbidden();

        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();
        $admin = $this->connecterAdmin();

        $config = $this->getJson('/api/v1/admin/courriel')->assertOk()->assertJsonPath('data.service', 'array');
        $this->assertStringNotContainsString('cle-smtp-secrete', (string) $config->getContent());

        $this->postJson('/api/v1/admin/courriel/test', ['destinataire' => 'pas-une-adresse'])->assertStatus(422);
        $this->postJson('/api/v1/admin/courriel/test', ['destinataire' => 'test@exemple.bf'])->assertOk()->assertJsonPath('data.envoye', true);
        $this->assertCount(1, $this->envoyes());
        $this->assertDatabaseHas('journal_audit', ['action' => 'TEST_COURRIEL', 'utilisateur_id' => $admin->id, 'sujet_libelle' => 'E-mail de test vers t***@exemple.bf']);
    }

    public function test_envoi_par_l_api_brevo_en_https_sans_smtp(): void
    {
        $requetes = [];
        $this->app->instance(HttpClientInterface::class, new MockHttpClient(function (string $methode, string $url, array $options) use (&$requetes): MockResponse {
            $requetes[] = ['methode' => $methode, 'url' => $url, 'options' => $options];

            return new MockResponse('{"messageId":"<id@smtp-relay.mailin.fr>"}', ['http_code' => 201]);
        }));
        config()->set('mail.default', 'brevo');
        config()->set('mail.mailers.brevo.key', 'cle-api-de-test');
        config()->set('mail.from.address', 'expediteur@exemple.bf');
        config()->set('app.url', 'https://epotracer.onrender.com');
        app('mail.manager')->forgetMailers();
        $u = Utilisateur::factory()->create(['prenom' => 'Awa']);

        $u->notify(new InvitationCompte);

        $this->assertCount(1, $requetes);
        $this->assertSame('POST', $requetes[0]['methode']);
        $this->assertSame('https://api.brevo.com/v3/smtp/email', $requetes[0]['url']);
        $this->assertContains('api-key: cle-api-de-test', $requetes[0]['options']['headers']);
        $corps = json_decode((string) $requetes[0]['options']['body'], true);
        $this->assertSame('[EPOTracer] Votre compte a été créé', $corps['subject']);
        $this->assertSame($u->email, $corps['to'][0]['email']);
        $this->assertStringContainsString('Bonjour Awa,', $corps['htmlContent']);
        $this->assertStringContainsString('Bonjour Awa,', $corps['textContent']);
        // Pas d'image en ligne avec l'API : le logo vient de l'adresse publique de l'application.
        $this->assertStringContainsString('https://epotracer.onrender.com/courriels/logo.jpeg', $corps['htmlContent']);
        $this->assertArrayNotHasKey('attachment', $corps);

        $config = $this->artisan('app:test-mail', ['destinataire' => 'test@exemple.bf']);
        $this->assertInstanceOf(PendingCommand::class, $config);
        $config->expectsOutputToContain('API Brevo')->doesntExpectOutputToContain('cle-api-de-test')->assertExitCode(0)->run();
    }

    public function test_etat_de_la_file_d_envoi_et_relance_des_echecs(): void
    {
        config()->set('mail.mailers.brevo.key', 'cle-api-secrete');
        $this->connecterAdmin();

        // Aucun passage du worker : l'écran le signale.
        $this->getJson('/api/v1/admin/courriel')->assertOk()
            ->assertJsonPath('data.file.actif', false)->assertJsonPath('data.file.echecs', 0)->assertJsonPath('data.file.derniere_erreur', null);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['uuid' => (string) Str::uuid(), 'displayName' => 'App\\Notifications\\InvitationCompte', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => [], 'attempts' => 5]),
            'exception' => "Symfony\\Component\\Mailer\\Exception\\HttpTransportException: Unauthorized (cle-api-secrete)\n#0 trace", 'failed_at' => now(),
        ]);
        Cache::put(EssaiEnvoi::BATTEMENT, time(), 3600);

        $etat = $this->getJson('/api/v1/admin/courriel')->assertOk()
            ->assertJsonPath('data.file.actif', true)->assertJsonPath('data.file.echecs', 1);
        $this->assertStringContainsString('Unauthorized', (string) $etat->json('data.file.derniere_erreur'));
        $this->assertStringNotContainsString('cle-api-secrete', (string) $etat->getContent());

        $this->postJson('/api/v1/admin/courriel/relancer')->assertOk()->assertJsonPath('data.echecs', 0)->assertJsonPath('data.en_attente', 1);
        $this->assertDatabaseHas('journal_audit', ['action' => 'RELANCE_COURRIELS']);
    }
}
