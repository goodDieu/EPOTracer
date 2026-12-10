# EPOTracer

Suivi des projets tutorés de l'École Polytechnique de Ouagadougou : sujets, équipes, encadrement,
achats, laboratoire, soutenances, entreprises partenaires et exports.

Ce dépôt réunit les deux applications, chacune avec son historique complet :

| Dossier | Application | Documentation |
| --- | --- | --- |
| [`api/`](api/) | API Laravel 13 (PHP 8.4, PostgreSQL) | [api/README.md](api/README.md) |
| [`spa/`](spa/) | Interface React 19 (Vite, TypeScript, Tailwind) | [spa/README.md](spa/README.md) |

Elles restent deux applications distinctes. Elles sont dans le même dépôt pour être construites et
déployées ensemble : l'interface et l'API partagent la même adresse, et donc le cookie de session.

## Lancer en local

Prérequis : PHP 8.4, Composer, PostgreSQL 18, Node.js 22 ou plus récent.

**API**, dans `api/` (installation détaillée dans [api/README.md](api/README.md)) :

```bash
cp .env.example .env          # puis renseigner la base de données
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve             # http://localhost:8000
```

Dans deux autres terminaux, toujours dans `api/`, lancez la file d'attente et les tâches planifiées :

```bash
php artisan queue:work        # e-mails, exports volumineux
php artisan schedule:work     # expiration des réservations, rappels
```

Après toute modification du `.env` ou mise à jour du code, lancez `php artisan queue:restart`, puis
relancez `queue:work`.

**Interface**, dans `spa/` :

```bash
npm install
npm run dev                   # http://localhost:5173
```

Vite relaie `/api` et `/sanctum` vers l'API sur le port 8000.

## Tests

```bash
cd api && php artisan test && vendor/bin/pint --test && vendor/bin/phpstan analyse
cd spa && npm test && npm run lint && npm run build
```

## Déploiement

Le déploiement gratuit (Render, Neon, Supabase Storage, Brevo) est décrit pas à pas dans
[docs/DEPLOIEMENT_RENDER.md](docs/DEPLOIEMENT_RENDER.md). Le `Dockerfile` et le `render.yaml` sont à la
racine.

## Secrets

Aucun secret n'est versionné : seuls les fichiers `.env.example` le sont. Les mots de passe, clés et
identifiants (base de données, Brevo, stockage…) se renseignent dans `api/.env`, ou dans les variables
d'environnement de l'hébergeur.
