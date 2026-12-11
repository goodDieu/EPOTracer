<?php

namespace Tests\Feature;

use App\Models\Etudiant;
use App\Models\Utilisateur;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Revue de sécurité automatisée : toute route de l'API exige une session, sauf la liste publique explicite ;
 * un étudiant sans équipe n'obtient aucune réponse réussie hors de son espace personnel.
 */
class RoutesProtegeesTest extends TestCase
{
    /** Routes publiques assumées (connexion, inscription, mot de passe oublié, en-tête de l'établissement). */
    private const PUBLIQUES = [
        'POST api/v1/auth/login', 'POST api/v1/auth/forgot-password', 'POST api/v1/auth/reset-password', 'POST api/v1/auth/email/resend',
        'POST api/v1/auth/register', 'POST api/v1/auth/register-company', 'GET api/v1/auth/verify-email/{id}/{hash}',
        'GET api/v1/etablissement', 'GET api/v1/etablissement/logo', 'GET api/v1/references/departements', 'GET api/v1/references/filieres', 'GET api/v1/references/classes',
    ];

    /** Routes qu'un étudiant authentifié, même sans équipe, peut légitimement appeler avec succès. */
    private const ESPACE_ETUDIANT = [
        'me', 'me/password', 'me/mot-de-passe-par-defaut', 'me/preferences', 'me/sessions', 'me/sessions/{empreinte}', 'me/tableau-de-bord', 'auth/logout', 'notifications', 'notifications/compteur', 'notifications/tout-lire',
        'equipes', 'invitations', 'sujets', 'sujets/similaires', 'base-connaissances', 'projets', 'projets/anterieurs', 'echeances', 'soutenances', 'rencontres', 'reservations', 'remises',
        'stock/categories', 'stock/catalogue', 'rapports/types', 'exports', 'references/instituts', 'references/filieres', 'references/classes', 'references/laboratoires',
    ];

    /** @return list<Route> */
    private function routesApi(): array
    {
        return array_values(array_filter(Routes::getRoutes()->getRoutes(), fn (Route $r): bool => str_starts_with($r->uri(), 'api/v1/')));
    }

    private function cle(Route $route): string
    {
        return collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first().' '.$route->uri();
    }

    private function url(Route $route): string
    {
        return '/'.preg_replace_callback('/\{([^}]+)\}/', fn (array $m): string => match ($m[1]) {
            'format' => 'pdf', 'empreinte' => hash('sha256', 'x'), default => (string) Str::uuid()
        }, $route->uri());
    }

    public function test_seules_les_routes_publiques_se_passent_de_session(): void
    {
        $sansSession = [];
        foreach ($this->routesApi() as $route) {
            $middlewares = $route->gatherMiddleware();
            if (! in_array('auth:sanctum', $middlewares, true)) {
                $sansSession[] = $this->cle($route);
            }
        }
        sort($sansSession);
        $attendues = self::PUBLIQUES;
        sort($attendues);
        $this->assertSame($attendues, $sansSession, 'Une route de l\'API n\'exige pas de session.');
        $this->assertGreaterThan(200, count($this->routesApi()));
    }

    public function test_un_visiteur_recoit_401_sur_chaque_route_protegee(): void
    {
        foreach ($this->routesApi() as $route) {
            if (in_array($this->cle($route), self::PUBLIQUES, true)) {
                continue;
            }
            $methode = strtolower((string) collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first());
            $reponse = $this->json($methode, $this->url($route));
            $this->assertSame(401, $reponse->getStatusCode(), $this->cle($route).' répond '.$reponse->getStatusCode().' à un visiteur.');
        }
    }

    public function test_un_etudiant_n_obtient_rien_hors_de_son_espace(): void
    {
        $etudiant = Utilisateur::factory()->create();
        Etudiant::create(['utilisateur_id' => $etudiant->id, 'ine' => 'N00000000001']);
        $this->connecter($etudiant);
        $fuites = [];
        foreach ($this->routesApi() as $route) {
            $cle = $this->cle($route);
            $chemin = Str::after($route->uri(), 'api/v1/');
            if (in_array($cle, self::PUBLIQUES, true) || in_array($chemin, self::ESPACE_ETUDIANT, true) || $chemin === 'auth/logout') {
                continue;
            }
            $methode = strtolower((string) collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first());
            $statut = $this->json($methode, $this->url($route), [])->getStatusCode();
            if ($statut < 400) {
                $fuites[] = $cle.' → '.$statut;
            }
        }
        $this->assertSame([], $fuites, 'Routes accessibles à un étudiant hors de son périmètre.');
    }
}
