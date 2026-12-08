<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Politique de mot de passe : 12 caractères minimum, lettres, chiffres et symboles,
        // absent des fuites connues (vérification réseau désactivée pendant les tests).
        Password::defaults(function (): Password {
            $regle = Password::min(12)->max(255)->letters()->numbers()->symbols();

            return $this->app->runningUnitTests() ? $regle : $regle->uncompromised();
        });

        // Routes publiques d'authentification : limite par adresse e-mail et par IP.
        RateLimiter::for('auth', function (Request $request): array {
            $email = mb_strtolower(trim((string) $request->input('email')));

            return [
                Limit::perMinute((int) config('securite.limites.auth_par_email'))->by('auth-email:'.$email.'|'.$request->ip()),
                Limit::perMinute((int) config('securite.limites.auth_par_ip'))->by('auth-ip:'.$request->ip()),
            ];
        });
    }
}
