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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Charge le jeu de démonstration (jury, présentations), y compris sur le site en ligne :
 * - uniquement si DEMO_AUTORISEE=true ;
 * - jamais par-dessus de vraies données (sujets, équipes, stock, archives) ;
 * - aucun e-mail n'est envoyé pendant le chargement ;
 * - --reinitialiser efface TOUTE la base puis recharge la démonstration (et le premier administrateur) ;
 * - --jeton (DEMO_REINITIALISER sur Render, sans console) : même effet, une seule fois par valeur.
 */
class ChargerDemo extends Command
{
    protected $signature = 'app:demo
        {--reinitialiser : Efface toute la base puis recharge la démonstration}
        {--jeton= : Réinitialisation à distance (DEMO_REINITIALISER) : effectuée une seule fois par valeur}';

    /** Dernier jeton de réinitialisation appliqué (conservé en base, survit aux redémarrages). */
    public const DERNIER_JETON = 'demo:reinitialisation';

    protected $description = 'Charge le jeu de démonstration EPOTracer (DEMO_AUTORISEE=true, alias DEMO_EMAIL, mot de passe DEMO_PASSWORD)';

    public function handle(): int
    {
        if (! Demo::autorisee()) {
            $this->components->error('Mode démonstration désactivé : ajoutez DEMO_AUTORISEE=true pour charger le jeu de démonstration.');

            return self::FAILURE;
        }

        $jeton = trim((string) $this->option('jeton'));
        if ($jeton !== '' && $this->jetonDejaApplique($jeton)) {
            $this->components->info('Réinitialisation « '.$jeton.' » déjà effectuée : rien n\'est effacé. Changez DEMO_REINITIALISER pour recommencer.');

            return self::SUCCESS;
        }

        if ($jeton !== '' && ($refus = $this->refusReinitialisationADistance()) !== null) {
            $this->components->error('Réinitialisation « '.$jeton.' » refusée, rien n\'est effacé : '.$refus);

            return self::FAILURE;
        }

        // Aucun e-mail pendant toute l'opération (réinitialisation, premier administrateur, chargement).
        config(['queue.default' => 'sync', 'mail.default' => 'array']);

        if ($this->option('reinitialiser') || $jeton !== '') {
            $this->components->warn($jeton !== ''
                ? 'Réinitialisation de la démo demandée (valeur « '.$jeton.' ») : base effacée puis démo chargée.'
                : 'Réinitialisation : toutes les données sont effacées.');
            // Chaque étape est vérifiée : en cas d'échec, la raison s'affiche dans les journaux.
            foreach ([['migrate:fresh', ['--force' => true]], ['app:initialiser', []]] as [$commande, $options]) {
                $code = Artisan::call($commande, $options);
                $sortie = trim(Artisan::output());
                if ($code !== 0) {
                    $this->components->error('Réinitialisation interrompue ('.$commande.') : '.Courriel::assainir($sortie));

                    return self::FAILURE;
                }
                if ($commande === 'app:initialiser' && $sortie !== '') {
                    $this->line($sortie);
                }
            }
        } elseif ($this->dejaCharge()) {
            $this->components->info('Le jeu de démonstration est déjà chargé.');

            return self::SUCCESS;
        } elseif (Sujet::exists() || Equipe::exists() || Composant::exists() || ProjetArchive::exists()) {
            $this->components->error('La base contient déjà des données réelles : rien n\'est chargé. Utilisez --reinitialiser pour repartir d\'une démonstration propre (tout est effacé).');

            return self::FAILURE;
        }

        try {
            // Tout ou rien : un chargement interrompu ne laisse pas de comptes à moitié créés (sans leurs alias).
            DB::transaction(fn () => app(DemoSeeder::class)->run());
        } catch (Throwable $e) {
            $this->components->error('Chargement interrompu : '.Courriel::assainir($e->getMessage()));

            return self::FAILURE;
        }

        if ($jeton !== '') {
            Cache::forever(self::DERNIER_JETON, $jeton);
        }
        $this->components->info('Jeu de démonstration chargé. Comptes : '.implode(', ', array_map(fn (string $e): string => Courriel::masquer(Demo::adresse($e)), array_keys(DemoSeeder::COMPTES))).'.');

        return self::SUCCESS;
    }

    /** Vérifications AVANT d'effacer quoi que ce soit (réinitialisation à distance, sans console). */
    private function refusReinitialisationADistance(): ?string
    {
        $demo = (string) config('deploiement.demo.mot_de_passe');
        $admin = config('deploiement.admin_initial');

        return match (true) {
            ! app()->environment('production', 'testing') => 'réservée au site en ligne (APP_ENV=production).',
            $demo === '' || $demo === Demo::MOT_DE_PASSE_DEVELOPPEMENT => 'renseignez DEMO_PASSWORD (différent du mot de passe de développement).',
            ! is_array($admin) || empty($admin['email']) || empty($admin['mot_de_passe']) => 'renseignez INITIAL_ADMIN_EMAIL et INITIAL_ADMIN_PASSWORD, sinon plus personne ne pourrait administrer le site.',
            default => null,
        };
    }

    private function jetonDejaApplique(string $jeton): bool
    {
        try {
            return Cache::get(self::DERNIER_JETON) === $jeton;
        } catch (Throwable) {
            return false;
        }
    }

    private function dejaCharge(): bool
    {
        return Utilisateur::whereIn('email', [Demo::adresse('admin@epotracer.local'), 'admin@epotracer.local'])->exists();
    }
}
