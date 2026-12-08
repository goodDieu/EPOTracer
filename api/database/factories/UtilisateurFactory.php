<?php

namespace Database\Factories;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Utilisateur>
 */
class UtilisateurFactory extends Factory
{
    protected $model = Utilisateur::class;

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->lastName(),
            'prenom' => fake()->firstName(),
            'email' => fake()->unique()->safeEmail(),
            'telephone' => null,
            'password' => static::$password ??= Hash::make('Motdepasse-Test-2026!'),
            'type_profil' => TypeProfil::Etudiant,
            'statut' => StatutCompte::Actif,
            'email_verified_at' => now(),
            'doit_changer_mot_de_passe' => false,
        ];
    }

    public function profil(TypeProfil $profil): static
    {
        return $this->state(fn (): array => ['type_profil' => $profil]);
    }

    public function statut(StatutCompte $statut): static
    {
        return $this->state(fn (): array => ['statut' => $statut]);
    }

    public function nonConfirme(): static
    {
        return $this->state(fn (): array => [
            'statut' => StatutCompte::EnAttenteConfirmation,
            'email_verified_at' => null,
        ]);
    }

    public function doitChangerMotDePasse(): static
    {
        return $this->state(fn (): array => ['doit_changer_mot_de_passe' => true]);
    }
}
