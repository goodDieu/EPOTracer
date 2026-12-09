# EPOTracer — API (v2)

API REST d'EPOTracer, construite avec **Laravel 13** et **PostgreSQL 18**.
L'interface est fournie par la SPA du dépôt voisin `../spa`.

## Prérequis

| Outil | Version |
| --- | --- |
| PHP | 8.4 (extensions `pdo_pgsql`, `intl`, `mbstring`) |
| Composer | 2.8+ |
| PostgreSQL | 18 |

## 1. Créer la base de données

Le script [`scripts/create-database.sql`](scripts/create-database.sql) crée le rôle applicatif
`epotracer_v2` (sans droits d'administration) et les bases `epotracer_v2` (développement) et
`epotracer_v2_test` (tests). Ces noms sont propres à la v2 pour ne pas entrer en collision avec un
autre projet. Le script est idempotent (relançable sans erreur) et ne supprime jamais rien. Le mot de
passe est passé en variable, il n'est jamais écrit dans le script.

Si `DB_PASSWORD` est déjà renseigné dans `.env`, cette commande le réutilise sans l'afficher :

```bash
sudo -u postgres psql -v ON_ERROR_STOP=1 -v mdp="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)" < scripts/create-database.sql
```

Sinon, choisissez un mot de passe fort, passez-le avec `-v mdp='…'` et reportez-le dans `DB_PASSWORD`.

## 2. Installer

```bash
composer install
cp .env.example .env        # puis renseigner DB_PASSWORD
php artisan key:generate
php artisan migrate --seed  # --seed crée les comptes de démonstration (hors production)
```

Créer un administrateur réel (le mot de passe est saisi de façon masquée) :

```bash
php artisan app:create-admin
```

## 3. Lancer

```bash
php artisan serve           # http://localhost:8000
```

Lancez ensuite la SPA (`npm run dev` dans `../spa`) et ouvrez http://localhost:5173.
Le serveur de développement Vite relaie `/api` et `/sanctum` vers l'API : la SPA et l'API
partagent ainsi la même origine et le cookie de session reste interne.

En développement, les e-mails (confirmation d'adresse, réinitialisation) sont écrits dans
`storage/logs/laravel.log` (`MAIL_MAILER=log`).

## Comptes de démonstration (développement uniquement)

> ⚠️ Ces comptes ne sont créés que hors production (`DemoSeeder`). Ne les utilisez jamais sur un serveur public.

Mot de passe commun : valeur de `DEMO_PASSWORD` dans `.env` — par défaut **`Demo-EPOTracer-2026!`**

| Profil | E-mail |
| --- | --- |
| Administrateur | `admin@epotracer.local` |
| Étudiant | `etudiant@epotracer.local` |
| Enseignant | `enseignant@epotracer.local` |
| CSAF | `csaf@epotracer.local` |
| Responsable de laboratoire | `labo@epotracer.local` |
| Entreprise | `entreprise@epotracer.local` |

## Tests et qualité

Les tests utilisent la base PostgreSQL `epotracer_v2_test` (aucune base SQLite).

```bash
php artisan test                                   # tests de fonctionnalité
vendor/bin/pint --test                             # style de code
vendor/bin/phpstan analyse --memory-limit=1G       # Larastan, niveau 7
```

## Routes (préfixe `/api/v1`)

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `/sanctum/csrf-cookie` | Dépose le cookie `XSRF-TOKEN` (à appeler avant toute requête mutative) |
| POST | `auth/login` | Connexion (comptes actifs et confirmés uniquement) |
| POST | `auth/logout` | Déconnexion |
| GET | `me` | Utilisateur connecté |
| PUT | `me/password` | Changement du mot de passe |
| POST | `auth/forgot-password` | Envoi d'un lien de réinitialisation |
| POST | `auth/reset-password` | Réinitialisation avec le jeton reçu |
| GET | `auth/verify-email/{id}/{hash}` | Lien signé de confirmation d'adresse |
| POST | `auth/email/resend` | Renvoi du lien de confirmation |

Les erreurs sont toujours en JSON : `{ "message": "…", "code": "…" }`. Codes principaux :
`IDENTIFIANTS_INVALIDES`, `COMPTE_NON_CONFIRME`, `COMPTE_EN_ATTENTE_ACTIVATION`, `COMPTE_DESACTIVE`,
`COMPTE_VERROUILLE` (423, avec `reessayer_dans`), `CHANGEMENT_MOT_DE_PASSE_REQUIS`, `JETON_INVALIDE`,
`LIEN_INVALIDE`, `NON_AUTHENTIFIE` (401), `VALIDATION` (422, avec `errors`), `TROP_DE_TENTATIVES` (429),
`SESSION_EXPIREE` (419).

## Sécurité

- Session Sanctum par cookie `HttpOnly`, `SameSite=Lax`, protection CSRF.
- Mots de passe : 12 caractères minimum, lettres, chiffres et symboles, refusés s'ils figurent dans une fuite connue.
- Limitation de débit des routes publiques (5/min par e-mail, 20/min par IP) et verrouillage temporaire
  du compte après 5 échecs (15 min) — réglables dans `config/securite.php`.
- En-têtes de sécurité (CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, HSTS en production).
- Journal d'audit `journal_audit` en ajout seul (refus des modifications au niveau du modèle **et** de la base).

## Organisation du code

```
app/
  Actions/Auth/        cas d'usage (un par action métier)
  Enums/               TypeProfil, StatutCompte, ActionAudit, CodeErreur
  Http/Controllers/Api/V1/  contrôleurs fins
  Http/Requests/       validation (FormRequest)
  Http/Resources/      sérialisation JSON
  Http/Middleware/     en-têtes de sécurité, changement de mot de passe imposé
  Services/            JournalAuditService
```
