#!/bin/sh
# Démarrage du conteneur : configuration, migrations, premier administrateur, puis services.
set -e
cd /var/www/api

# Adresse publique : celle fournie par Render si elle n'est pas renseignée.
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost:${PORT:-10000}}}"
export FRONTEND_URL="${FRONTEND_URL:-$APP_URL}"
export CORS_ALLOWED_ORIGINS="${CORS_ALLOWED_ORIGINS:-$APP_URL}"
HOTE="$(printf '%s' "$APP_URL" | sed -E 's#^https?://##; s#/.*$##')"
export SANCTUM_STATEFUL_DOMAINS="${SANCTUM_STATEFUL_DOMAINS:-$HOTE}"

# APP_KEY : une valeur générée par l'hébergeur est convertie en clé AES-256 valide (32 octets).
if [ -z "$APP_KEY" ]; then
    echo "APP_KEY manquante : renseignez-la dans les variables d'environnement." >&2
    exit 1
fi
case "$APP_KEY" in
    base64:*) ;;
    *) APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_KEY"), true));')"; export APP_KEY ;;
esac

# Base de données : PostgreSQL obligatoire (jamais de repli silencieux sur SQLite).
if [ "${DB_CONNECTION:-pgsql}" != "pgsql" ]; then
    echo "DB_CONNECTION=$DB_CONNECTION : EPOTracer fonctionne uniquement avec PostgreSQL (DB_CONNECTION=pgsql)." >&2
    exit 1
fi
if [ -z "$DATABASE_URL" ] && [ -z "$DB_URL" ] && [ -z "$DB_HOST" ]; then
    echo "Base de données non configurée : renseignez DATABASE_URL (chaîne de connexion directe Neon, ?sslmode=require)." >&2
    # Diagnostic sans secret : noms des variables reçues (jamais leurs valeurs).
    echo "Variables reçues (noms seulement) : $(env | cut -d= -f1 | grep -v '^_$' | sort | tr '\n' ' ')" >&2
    exit 1
fi

sed "s/__PORT__/${PORT:-10000}/" /etc/nginx/epotracer.conf.modele > /etc/nginx/http.d/epotracer.conf

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
chown -R www-data:www-data storage bootstrap/cache

php artisan migrate --force
php artisan app:initialiser || echo "Initialisation incomplète : voir le message ci-dessus." >&2

# La file d'attente (e-mails) et le planificateur tournent sous www-data : on vérifie AVANT de démarrer
# que cet utilisateur, avec le même environnement que supervisord, joint bien la base.
if ! su -m -s /bin/sh www-data -c 'HOME=/home/www-data USER=www-data php /var/www/api/artisan migrate:status >/dev/null'; then
    echo "ERREUR : l'utilisateur www-data (file d'attente des e-mails, planificateur) ne peut pas se connecter à la base." >&2
    echo "Les e-mails ne partiraient pas : démarrage interrompu (Render garde la version précédente en ligne)." >&2
    exit 1
fi
echo "Base de données joignable par la file d'attente et le planificateur."

# Mode démonstration (DEMO_AUTORISEE=true) : jeu de démo chargé une seule fois, jamais par-dessus de vraies données.
# DEMO_REINITIALISER=<valeur libre> : efface la base et recharge la démo, une seule fois par valeur.
if [ "${DEMO_AUTORISEE:-false}" = "true" ]; then
    if [ -n "${DEMO_REINITIALISER:-}" ]; then
        php artisan app:demo --jeton="$DEMO_REINITIALISER" || echo "Jeu de démonstration non chargé : voir le message ci-dessus." >&2
    else
        php artisan app:demo || echo "Jeu de démonstration non chargé : voir le message ci-dessus." >&2
    fi
fi

exec supervisord -c /etc/supervisord.conf
