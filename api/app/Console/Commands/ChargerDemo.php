<?php

namespace App\Console\Commands;

use App\Models\Composant;
use App\Models\Equipe;
use App\Models\ProjetArchive;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Support\Courriels\Courriel;
use App\Support\Demo;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Charge le jeu de démonstration (jury, présentations), y compris sur le site en ligne :
 * - uniquement si DEMO_AUTORISEE=true ;
 * - jamais par-dessus de vraies données (sujets, équipes, stock, archives) ;
 * - aucun e-mail n'est envoyé pendant le chargement ;
 * - --reinitialiser efface TOUTE la base puis recharge la démonstration (et le premier administrateur).
 */
class ChargerDemo extends Command
{
    protected $signature = 'app:demo {--reinitialiser : Efface toute la base puis recharge la démonstration}';

    protected $description = 'Charge le jeu de démonstration EPOTracer (DEMO_AUTORISEE=true, alias DEMO_EMAIL, mot de passe DEMO_PASSWORD)';

    public function handle(): int
    {
        if (! Demo::autorisee()) {
            $this->components->error('Mode démonstration désactivé : ajoutez DEMO_AUTORISEE=true pour charger le jeu de démonstration.');

            return self::FAILURE;
        }

        if ($this->option('reinitialiser')) {
            $this->components->warn('Réinitialisation : toutes les données sont effacées.');
            Artisan::call('migrate:fresh', ['--force' => true]);
            Artisan::call('app:initialiser');
        } elseif ($this->dejaCharge()) {
            $this->components->info('Le jeu de démonstration est déjà chargé.');

            return self::SUCCESS;
        } elseif (Sujet::exists() || Equipe::exists() || Composant::exists() || ProjetArchive::exists()) {
            $this->components->error('La base contient déjà des données réelles : rien n\'est chargé. Utilisez --reinitialiser pour repartir d\'une démonstration propre (tout est effacé).');

            return self::FAILURE;
        }

        // Aucun e-mail pendant le chargement : les notifications restent dans l'application.
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        try {
            app(DemoSeeder::class)->run();
        } catch (Throwable $e) {
            $this->components->error('Chargement interrompu : '.Courriel::assainir($e->getMessage()));

            return self::FAILURE;
        }

        $this->components->info('Jeu de démonstration chargé. Comptes : '.implode(', ', array_map(fn (string $e): string => Courriel::masquer(Demo::adresse($e)), array_keys(DemoSeeder::COMPTES))).'.');

        return self::SUCCESS;
    }

    private function dejaCharge(): bool
    {
        return Utilisateur::whereIn('email', [Demo::adresse('admin@epotracer.local'), 'admin@epotracer.local'])->exists();
    }
}
