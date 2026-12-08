<?php

namespace Tests\Feature\Auth;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Illuminate\Cache\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    public function test_un_compte_actif_se_connecte_et_recoit_son_profil(): void
    {
        $utilisateur = Utilisateur::factory()->profil(TypeProfil::Enseignant)->create([
            'nom' => 'Kabore', 'prenom' => 'Issouf', 'email' => 'issouf@exemple.bf',
        ]);

        $this->postJson('/api/v1/auth/login', ['email' => '  ISSOUF@exemple.bf ', 'password' => self::MOT_DE_PASSE])
            ->assertOk()
            ->assertJsonPath('data.nom_complet', 'Issouf Kabore')
            ->assertJsonPath('data.type_profil.code', 'ENSEIGNANT')
            ->assertJsonPath('data.type_profil.libelle', 'Enseignant')
            ->assertJsonPath('data.doit_changer_mot_de_passe', false)
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($utilisateur, 'web');
        $this->assertNotNull($utilisateur->fresh()?->derniere_connexion);
        $this->assertDatabaseHas('journal_audit', [
            'action' => ActionAudit::Connexion->value,
            'utilisateur_id' => $utilisateur->id,
            'acteur_libelle' => 'Issouf Kabore',
        ]);
    }

    public function test_un_mauvais_mot_de_passe_renvoie_une_erreur_generique(): void
    {
        $utilisateur = Utilisateur::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => 'mauvais-mot-de-passe'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'IDENTIFIANTS_INVALIDES');

        $this->assertGuest('web');
        $this->assertSame(1, $utilisateur->fresh()?->tentatives_connexion_echouees);
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::ConnexionEchouee->value, 'sujet_id' => $utilisateur->id]);
    }

    public function test_une_adresse_inconnue_renvoie_la_meme_erreur(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'inconnu@exemple.bf', 'password' => self::MOT_DE_PASSE])
            ->assertStatus(422)
            ->assertJsonPath('code', 'IDENTIFIANTS_INVALIDES');
    }

    public function test_les_champs_sont_valides(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'pas-un-email'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION')
            ->assertJsonValidationErrors(['email', 'password']);
    }

    /**
     * @return array<string, array{0: StatutCompte, 1: bool, 2: string}>
     */
    public static function statutsRefuses(): array
    {
        return [
            'en attente de confirmation' => [StatutCompte::EnAttenteConfirmation, false, 'COMPTE_NON_CONFIRME'],
            'adresse non vérifiée' => [StatutCompte::Actif, false, 'COMPTE_NON_CONFIRME'],
            'en attente d\'activation' => [StatutCompte::EnAttenteActivation, true, 'COMPTE_EN_ATTENTE_ACTIVATION'],
            'désactivé' => [StatutCompte::Desactive, true, 'COMPTE_DESACTIVE'],
        ];
    }

    #[DataProvider('statutsRefuses')]
    public function test_seuls_les_comptes_actifs_et_confirmes_se_connectent(StatutCompte $statut, bool $verifie, string $code): void
    {
        $utilisateur = Utilisateur::factory()->statut($statut)->create(['email_verified_at' => $verifie ? now() : null]);

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertForbidden()
            ->assertJsonPath('code', $code);

        $this->assertGuest('web');
    }

    public function test_le_compte_est_verrouille_apres_cinq_echecs_puis_deverrouille(): void
    {
        $utilisateur = Utilisateur::factory()->create();

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => 'mauvais'])
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => 'mauvais'])
            ->assertStatus(423)
            ->assertJsonPath('code', 'COMPTE_VERROUILLE')
            ->assertJsonStructure(['reessayer_dans']);

        $this->assertTrue($utilisateur->fresh()?->estVerrouille());
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::CompteVerrouille->value, 'sujet_id' => $utilisateur->id]);

        $this->travel(16)->minutes();
        app(RateLimiter::class)->clear('auth-email:'.$utilisateur->email.'|127.0.0.1');

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertOk();
    }

    public function test_un_compte_verrouille_refuse_le_bon_mot_de_passe(): void
    {
        $utilisateur = Utilisateur::factory()->create();
        $utilisateur->forceFill(['verrouille_jusqu_au' => now()->addMinutes(10)])->save();

        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertStatus(423)
            ->assertJsonPath('code', 'COMPTE_VERROUILLE');

        $this->assertGuest('web');
    }

    public function test_la_connexion_est_limitee_en_debit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'quelquun@exemple.bf', 'password' => 'x']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'quelquun@exemple.bf', 'password' => 'x'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TROP_DE_TENTATIVES');
    }

    public function test_une_requete_hors_spa_est_refusee_proprement(): void
    {
        $utilisateur = Utilisateur::factory()->create();

        $this->withHeaders(['Origin' => 'https://autre-site.example', 'Referer' => 'https://autre-site.example/'])
            ->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertStatus(400)
            ->assertJsonPath('code', 'ACCES_REFUSE');
    }
}
