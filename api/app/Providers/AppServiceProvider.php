<?php

namespace App\Providers;

use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\BonRemise;
use App\Models\CategorieComposant;
use App\Models\Classe;
use App\Models\Composant;
use App\Models\Defaut;
use App\Models\DemandeCompteEntreprise;
use App\Models\DemandeParrainage;
use App\Models\Departement;
use App\Models\Document;
use App\Models\Echeance;
use App\Models\Equipe;
use App\Models\Etablissement;
use App\Models\EtudiantAutorise;
use App\Models\Export;
use App\Models\Filiere;
use App\Models\GrilleEvaluation;
use App\Models\ImportEtudiants;
use App\Models\Institut;
use App\Models\Inventaire;
use App\Models\Laboratoire;
use App\Models\LigneAchat;
use App\Models\LigneApprovisionnement;
use App\Models\LigneInventaire;
use App\Models\LigneRemise;
use App\Models\ListeAchat;
use App\Models\Lot;
use App\Models\MembreEquipe;
use App\Models\ModeleComposant;
use App\Models\Projet;
use App\Models\ProjetArchive;
use App\Models\PropositionAlternative;
use App\Models\Rencontre;
use App\Models\Reservation;
use App\Models\RessourceProjet;
use App\Models\Signalement;
use App\Models\Soutenance;
use App\Models\Sujet;
use App\Models\Transmission;
use App\Models\Utilisateur;
use App\Policies\AdministrationPolicy;
use App\Support\Courriels\EssaiEnvoi;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Client HTTP des services d'e-mail par API (remplaçable dans les tests).
        $this->app->bind(HttpClientInterface::class, fn (): HttpClientInterface => HttpClient::create(['timeout' => 20]));
    }

    public function boot(): void
    {
        // Brevo par API HTTPS (port 443) : seule option quand l'hébergeur bloque le SMTP (Render gratuit).
        // Battement de cœur de la file d'attente (au plus une écriture par minute) : l'écran
        // Établissement indique ainsi si les e-mails sont réellement traités.
        // Dans les journaux (Render) : une ligne au démarrage de la file, puis toutes les 10 minutes, avec le nombre
        // d'e-mails en attente. Sans ces lignes, la file ne tourne pas ; avec des e-mails en attente qui ne baissent
        // jamais, elle ne les voit pas (autre base, autre file).
        Queue::looping(function (Looping $evenement): void {
            static $dernier = 0;
            static $journal = 0;
            if (time() - $dernier >= 60) {
                $dernier = time();
                Cache::put(EssaiEnvoi::BATTEMENT, time(), 3600);
            }
            if (time() - $journal >= 600) {
                $message = $journal === 0 ? 'File d\'attente démarrée' : 'File d\'attente active';
                $journal = time();
                Log::info($message.' : connexion '.$evenement->connectionName.', file '.$evenement->queue.', '.DB::table('jobs')->count().' e-mail(s) en attente.');
            }
        });

        Mail::extend('brevo', fn (array $config): TransportInterface => (new BrevoTransportFactory(null, $this->app->make(HttpClientInterface::class)))
            ->create(new Dsn('brevo+api', 'default', (string) ($config['key'] ?? ''))));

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
        Route::model('archive', ProjetArchive::class);
        Route::model('ressource', RessourceProjet::class);
        Route::model('echeance', Echeance::class);
        Route::model('soutenance', Soutenance::class);
        Route::model('rencontre', Rencontre::class);
        Route::model('document', Document::class);
        Route::model('signalement', Signalement::class);
        Route::model('membre', MembreEquipe::class);
        Route::model('demande', DemandeCompteEntreprise::class);
        Route::model('categorie', CategorieComposant::class);
        Route::model('modele', ModeleComposant::class);
        Route::model('composant', Composant::class);
        Route::model('lot', Lot::class);
        Route::model('reservation', Reservation::class);
        Route::model('inventaire', Inventaire::class);
        Route::model('ligneInventaire', LigneInventaire::class);
        Route::model('defaut', Defaut::class);
        Route::model('liste', ListeAchat::class);
        Route::model('ligneAchat', LigneAchat::class);
        Route::model('ligneAppro', LigneApprovisionnement::class);
        Route::model('transmission', Transmission::class);
        Route::model('bon', BonRemise::class);
        Route::model('ligneRemise', LigneRemise::class);
        Route::model('alternative', PropositionAlternative::class);
        Route::model('equipe', Equipe::class);
        Route::model('demandeParrainage', DemandeParrainage::class);
        Route::model('grille', GrilleEvaluation::class);
        Route::model('export', Export::class);
        Gate::define('administrer', fn (Utilisateur $utilisateur): bool => $utilisateur->estAdministrateur());
        Gate::define('csaf', fn (Utilisateur $utilisateur): bool => $utilisateur->estCsaf());
        Gate::define('gerer-stock', fn (Utilisateur $utilisateur): bool => $utilisateur->estAdministrateur()
            || ($utilisateur->type_profil === TypeProfil::ResponsableLaboratoire && $utilisateur->laboratoiresGeres() !== []));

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
