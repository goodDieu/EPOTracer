<?php

namespace App\Http\Middleware;

use App\Enums\CodeErreur;
use App\Exceptions\ApiException;
use App\Models\Utilisateur;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tant que l'utilisateur doit changer son mot de passe, seules les routes
 * « me », « me/password » et « auth/logout » restent accessibles.
 */
class EnsurePasswordIsChanged
{
    /** @var list<string> */
    private const ROUTES_AUTORISEES = ['v1.me', 'v1.me.password', 'v1.auth.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if ($utilisateur instanceof Utilisateur
            && $utilisateur->doitChangerMotDePasse()
            && ! in_array($request->route()?->getName(), self::ROUTES_AUTORISEES, true)) {
            throw new ApiException(
                'Vous devez changer votre mot de passe avant de continuer.',
                CodeErreur::ChangementMotDePasseRequis,
                403,
            );
        }

        return $next($request);
    }
}
