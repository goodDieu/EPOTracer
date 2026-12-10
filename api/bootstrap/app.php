<?php

use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$estApi = fn (Request $request): bool => $request->is('api/*') || $request->is('sanctum/*') || $request->expectsJson();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Derrière le répartiteur de charge de l'hébergeur (Render) : HTTPS et adresse IP réelle du client.
        $middleware->trustProxies(at: (string) env('TRUSTED_PROXIES', '127.0.0.1'));
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['password.changed' => EnsurePasswordIsChanged::class]);
        // Pas de page de connexion côté API : les invités reçoivent un 401 JSON.
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : config('app.frontend_url').'/connexion');
    })
    ->withExceptions(function (Exceptions $exceptions) use ($estApi): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $estApi($request));

        // Une erreur métier (règle non respectée, droits) est une réponse attendue : elle n'encombre pas le journal.
        $exceptions->dontReport(ApiException::class);

        // Lien signé expiré ou altéré : un navigateur est renvoyé vers la SPA.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if (! $request->expectsJson() && $request->routeIs('v1.auth.verify-email')) {
                return redirect()->away(config('app.frontend_url').'/email-confirme?etat=invalide');
            }

            return response()->json(['message' => 'Ce lien est invalide ou a expiré.', 'code' => CodeErreur::LienInvalide->value], 403);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($estApi) {
            if ($estApi($request)) {
                return response()->json(['message' => 'Vous devez être connecté.', 'code' => CodeErreur::NonAuthentifie->value], 401);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($estApi) {
            if ($estApi($request)) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'code' => CodeErreur::Validation->value,
                    'errors' => $e->errors(),
                ], $e->status);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($estApi) {
            if ($estApi($request)) {
                return response()->json(['message' => 'Action non autorisée.', 'code' => CodeErreur::AccesRefuse->value], 403);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($estApi) {
            if ($estApi($request)) {
                return response()->json([
                    'message' => 'Trop de tentatives. Patientez avant de réessayer.',
                    'code' => CodeErreur::TropDeTentatives->value,
                ], 429, $e->getHeaders());
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($estApi) {
            if ($estApi($request)) {
                return response()->json(['message' => 'Ressource introuvable.', 'code' => CodeErreur::Introuvable->value], 404);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($estApi) {
            if (! $estApi($request)) {
                return null;
            }

            $status = $e->getStatusCode();

            if ($status === 419) {
                return response()->json([
                    'message' => 'Votre session a expiré. Rechargez la page.',
                    'code' => CodeErreur::SessionExpiree->value,
                ], 419);
            }

            return null;
        });
    })->create();
