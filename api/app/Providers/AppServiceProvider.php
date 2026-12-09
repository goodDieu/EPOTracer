<?php

namespace App\Providers;

use App\Models\AnneeAcademique;
use App\Models\Classe;
use App\Models\DemandeCompteEntreprise;
use App\Models\Departement;
use App\Models\Document;
use App\Models\Echeance;
use App\Models\Etablissement;
use App\Models\EtudiantAutorise;
use App\Models\Filiere;
use App\Models\ImportEtudiants;
use App\Models\Institut;
use App\Models\Laboratoire;
use App\Models\MembreEquipe;
use App\Models\Projet;
use App\Models\Rencontre;
use App\Models\Signalement;
use App\Models\Soutenance;
use App\Models\Sujet;
use App\Models\Utilisateur;
use App\Policies\AdministrationPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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

        foreach ([Institut::class, Departement::class, Filiere::class, Classe::class, AnneeAcademique::class,
            Laboratoire::class, EtudiantAutorise::class, Etablissement::class] as $modele) {
            Gate::policy($modele, AdministrationPolicy::class);
        }
        Route::model('compte', Utilisateur::class);
        Route::model('annee', AnneeAcademique::class);
        Route::model('etudiantAutorise', EtudiantAutorise::class);
        Route::model('import', ImportEtudiants::class);
        Route::model('sujet', Sujet::class);
        Route::model('projet', Projet::class);
        Route::model('echeance', Echeance::class);
        Route::model('soutenance', Soutenance::class);
        Route::model('rencontre', Rencontre::class);
        Route::model('document', Document::class);
        Route::model('signalement', Signalement::class);
        Route::model('membre', MembreEquipe::class);
        Route::model('demande', DemandeCompteEntreprise::class);
        Gate::define('administrer', fn (Utilisateur $utilisateur): bool => $utilisateur->estAdministrateur());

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
