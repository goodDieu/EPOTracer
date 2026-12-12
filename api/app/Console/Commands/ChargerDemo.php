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
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Charge le jeu de démonstration, en développement et pour les tests uniquement (jamais sur le site en ligne) :
 * - jamais par-dessus de vraies données (sujets, équipes, stock, archives) ;
 * - aucun e-mail n'est envoyé pendant le chargement ;
 * - --reinitialiser efface TOUTE la base locale puis recharge la démonstration (et le premier administrateur).
 */
class ChargerDemo extends Command
{
    protected $signature = 'app:demo {--reinitialiser : Efface toute la base locale puis recharge la démonstration}';

    protected $description = 'Charge le jeu de démonstration EPOTracer en local (développement, tests)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->components->error('Le jeu de démonstration ne se charge jamais sur le site en ligne : créez les comptes depuis l\'administration.');

            return self::FAILURE;
        }

        // Aucun e-mail pendant toute l'opération.
        config(['queue.default' => 'sync', 'mail.default' => 'array']);

        if ($this->option('reinitialiser')) {
            $this->components->warn('Réinitialisation : toutes les données locales sont effacées.');
            foreach ([['migrate:fresh', ['--force' => true]], ['app:initialiser', []]] as [$commande, $options]) {
                if (Artisan::call($commande, $options) !== 0) {
                    $this->components->error('Réinitialisation interrompue ('.$commande.') : '.Courriel::assainir(trim(Artisan::output())));

                    return self::FAILURE;
                }
            }
        } elseif ($this->dejaCharge()) {
            $this->components->info('Le jeu de démonstration est déjà chargé.');

            return self::SUCCESS;
        } elseif (Sujet::exists() || Equipe::exists() || Composant::exists() || ProjetArchive::exists()) {
            $this->components->error('La base contient déjà des données : rien n\'est chargé. Utilisez --reinitialiser pour repartir d\'une démonstration propre (tout est effacé).');

            return self::FAILURE;
        }

        try {
            // Tout ou rien : un chargement interrompu ne laisse pas de comptes à moitié créés.
            DB::transaction(fn () => app(DemoSeeder::class)->run());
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
