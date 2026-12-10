<?php

namespace App\Support\Courriels;

use App\Notifications\CourrielTest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Envoi immédiat d'un e-mail de test et diagnostic lisible en cas d'échec.
 * Utilisé par la commande app:test-mail et par l'écran « Établissement ».
 */
final class EssaiEnvoi
{
    /** Clé de cache du dernier passage du worker de la file d'attente. */
    public const BATTEMENT = 'file-attente:battement';

    /**
     * État de la file d'envoi : e-mails en attente, envois en échec (dernière erreur, sans secret)
     * et dernier passage du worker (actif s'il s'est manifesté depuis moins de 5 minutes).
     *
     * @return array{en_attente: int, echecs: int, derniere_erreur: string|null, dernier_echec: string|null, dernier_passage: string|null, actif: bool}
     */
    public static function file(): array
    {
        $echec = DB::table('failed_jobs')->latest('failed_at')->first(['exception', 'failed_at']);
        $battement = Cache::get(self::BATTEMENT);
        $passage = is_numeric($battement) ? (int) $battement : null;

        return [
            'en_attente' => DB::table('jobs')->count(),
            'echecs' => DB::table('failed_jobs')->count(),
            'derniere_erreur' => $echec !== null ? Courriel::assainir(strtok((string) $echec->exception, "\n") ?: '') : null,
            'dernier_echec' => $echec !== null ? Carbon::parse((string) $echec->failed_at)->toIso8601String() : null,
            'dernier_passage' => $passage !== null ? Carbon::createFromTimestamp($passage)->toIso8601String() : null,
            'actif' => $passage !== null && time() - $passage < 300,
        ];
    }

    /**
     * Configuration actuelle, sans aucun secret.
     *
     * @return array{service: string, hote: string|null, port: int|null, chiffrement: string, identifiant_renseigne: bool, cle_renseignee: bool, expediteur: string, nom_expediteur: string, reponse: string|null, envoi_reel: bool}
     */
    public static function configuration(): array
    {
        $service = (string) config('mail.default');
        $smtp = $service === 'smtp';
        $brevo = $service === 'brevo';
        $port = $smtp ? (int) config('mail.mailers.smtp.port') : ($brevo ? 443 : null);

        return [
            'service' => $service,
            'hote' => $smtp ? (string) config('mail.mailers.smtp.host') : ($brevo ? 'api.brevo.com' : null),
            'port' => $port,
            'chiffrement' => match (true) {
                $brevo => 'HTTPS (API Brevo)',
                ! $smtp => 'sans objet',
                $port === 465 || config('mail.mailers.smtp.scheme') === 'smtps' => 'TLS direct (smtps)',
                (bool) config('mail.mailers.smtp.require_tls') => 'STARTTLS obligatoire',
                default => 'STARTTLS si disponible',
            },
            'identifiant_renseigne' => $brevo || (string) config('mail.mailers.smtp.username') !== '',
            'cle_renseignee' => $brevo ? (string) config('mail.mailers.brevo.key') !== '' : (string) config('mail.mailers.smtp.password') !== '',
            'expediteur' => (string) config('mail.from.address'),
            'nom_expediteur' => (string) config('mail.from.name'),
            'reponse' => config('mail.reply_to.address') ?: null,
            'envoi_reel' => ! in_array($service, ['log', 'array'], true),
        ];
    }

    /**
     * @return array{envoye: bool, message: string, conseil: string|null}
     */
    public static function envoyer(string $destinataire, ?string $demandeur = null): array
    {
        try {
            Notification::route('mail', $destinataire)->notifyNow(new CourrielTest($demandeur));
        } catch (Throwable $erreur) {
            $message = Courriel::assainir($erreur->getMessage());

            return ['envoye' => false, 'message' => $message, 'conseil' => self::conseil($message)];
        }

        $service = (string) config('mail.default');

        return [
            'envoye' => true,
            'message' => in_array($service, ['log', 'array'], true)
                ? 'E-mail généré, mais le service « '.$service.' » ne l\'envoie pas réellement (voir storage/logs/laravel.log). Passez MAIL_MAILER à smtp pour Brevo.'
                : 'E-mail remis à '.(self::configuration()['hote'] ?? $service).'. Vérifiez la boîte de réception (et les indésirables) de '.$destinataire.'.',
            'conseil' => null,
        ];
    }

    private static function conseil(string $message): ?string
    {
        $m = mb_strtolower($message);

        return match (true) {
            str_contains($m, 'api.brevo.com') && (str_contains($m, '401') || str_contains($m, 'unauthorized') || str_contains($m, 'key not found')) => 'Clé API refusée : vérifiez BREVO_API_KEY (Brevo > SMTP & API > API keys) et, dans Brevo > Security > Authorised IPs, que les adresses inconnues ne sont pas bloquées.',
            str_contains($m, 'authenticat') || str_contains($m, '535') => 'Identifiants refusés : vérifiez MAIL_USERNAME (identifiant SMTP Brevo) et MAIL_PASSWORD (clé SMTP, pas la clé API), puis lancez php artisan config:clear.',
            str_contains($m, 'sender') || str_contains($m, 'expéditeur') || str_contains($m, '550') || str_contains($m, '553') => 'Expéditeur refusé : MAIL_FROM_ADDRESS doit être un expéditeur ou un domaine vérifié dans Brevo.',
            str_contains($m, 'tls') || str_contains($m, 'ssl') || str_contains($m, 'crypto') => 'Problème de chiffrement : utilisez MAIL_PORT=587 avec MAIL_SCHEME=smtp (STARTTLS), ou le port 465 avec MAIL_SCHEME=smtps.',
            str_contains($m, 'connection') || str_contains($m, 'timed out') || str_contains($m, 'getaddrinfo') || str_contains($m, 'refused') => 'Serveur injoignable : vérifiez MAIL_HOST, MAIL_PORT et que le pare-feu autorise les connexions sortantes vers ce port.',
            default => null,
        };
    }
}
