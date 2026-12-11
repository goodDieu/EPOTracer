<?php

namespace Tests;

use App\Enums\TypeProfil;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Filiere;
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

    /** Crée une classe dans une filière du département (filière « Tronc commun » par défaut). */
    protected function classe(Departement|string $departement, string $nom, string $filiere = 'Tronc commun'): Classe
    {
        $departementId = $departement instanceof Departement ? $departement->id : $departement;
        $f = Filiere::firstOrCreate(['departement_id' => $departementId, 'nom' => $filiere]);

        return Classe::create(['departement_id' => $departementId, 'filiere_id' => $f->id, 'nom' => $nom]);
    }

    protected function connecter(Utilisateur $utilisateur): static
    {
        $this->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE])
            ->assertOk();

        return $this;
    }
}
