<?php

namespace Tests\Feature\Auth;

use App\Enums\ActionAudit;
use App\Models\Utilisateur;
use Tests\TestCase;

class SessionTest extends TestCase
{
    public function test_me_sans_session_renvoie_401_json(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Vous devez être connecté.', 'code' => 'NON_AUTHENTIFIE']);
    }

    public function test_me_sans_en_tete_json_renvoie_aussi_401_json(): void
    {
        $this->withHeaders(['Accept' => 'text/html'])
            ->get('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'NON_AUTHENTIFIE');
    }

    public function test_me_renvoie_l_utilisateur_connecte(): void
    {
        $utilisateur = Utilisateur::factory()->create(['nom' => 'Ouedraogo', 'prenom' => 'Amadou']);

        $this->connecter($utilisateur)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $utilisateur->id)
            ->assertJsonPath('data.nom_complet', 'Amadou Ouedraogo')
            ->assertJsonPath('data.statut.code', 'ACTIF')
            ->assertJsonPath('data.email_verifie', true)
            ->assertJsonPath('data.chef_departement', null)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
    }

    public function test_la_deconnexion_ferme_la_session_et_est_journalisee(): void
    {
        $utilisateur = Utilisateur::factory()->create();

        $this->connecter($utilisateur)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertGuest('web');
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAudit::Deconnexion->value, 'utilisateur_id' => $utilisateur->id]);
    }

    public function test_la_deconnexion_exige_une_session(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_une_route_inconnue_renvoie_404_json(): void
    {
        $this->getJson('/api/v1/nexiste-pas')
            ->assertNotFound()
            ->assertJsonPath('code', 'INTROUVABLE');
    }
}
