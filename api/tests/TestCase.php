<?php

namespace Tests;

use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public const MOT_DE_PASSE = 'Motdepasse-Test-2026!';

    protected function setUp(): void
    {
        parent::setUp();

        // Simule les requêtes de la SPA (domaine « stateful » de Sanctum).
        $this->withHeaders([
            'Accept' => 'application/json',
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);
    }

    /** Crée un administrateur actif et ouvre sa session. */
    /**
     * @param  array<string, mixed>  $attributs
     */
    protected function connecterAdmin(array $attributs = []): Utilisateur
    {
        $admin = Utilisateur::factory()->profil(TypeProfil::Administrateur)->create($attributs);
        $this->connecter($admin);

        return $admin;
    }

    protected function connecter(Utilisateur $utilisateur): static
    {
        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertOk();

        return $this;
    }
}
