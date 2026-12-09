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

### Mise à jour d'une installation existante

```bash
php artisan migrate
php artisan db:seed   # développement uniquement : complète le jeu de démonstration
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
(c'est aussi le mot de passe par défaut de l'administrateur de démonstration).

| Profil | E-mail |
| --- | --- |
| Administrateur | `admin@epotracer.local` |
| Étudiant | `etudiant@epotracer.local` |
| Enseignant, chef du département Génie Informatique | `enseignant@epotracer.local` |
| CSAF | `csaf@epotracer.local` |
| Responsable de laboratoire | `labo@epotracer.local` |
| Entreprise | `entreprise@epotracer.local` |

Le jeu de démonstration reproduit l'École Polytechnique de Ouagadougou : 2 instituts (IGIT, IGEE),
3 départements avec leur chef, filières et classes, 3 années universitaires (dont 2025-2026 ouverte),
2 laboratoires, une liste officielle de 30 étudiants (12 déjà inscrits), des comptes dans chaque état
(en attente de confirmation, en attente d'activation, désactivé, invitation en cours ou expirée)
une demande de compte entreprise en attente et trois équipes (Les Bâtisseurs, Solaire Connect,
Vision IA) avec une invitation en attente. Il peut être relancé sans créer de doublons :

```bash
php artisan db:seed
```

## Tests et qualité

Les tests utilisent la base PostgreSQL `epotracer_v2_test` (aucune base SQLite).

```bash
php artisan test                                   # tests de fonctionnalité
vendor/bin/pint --test                             # style de code
vendor/bin/phpstan analyse --memory-limit=1G       # Larastan, niveau 7
```

## Routes (préfixe `/api/v1`)

Toutes les listes acceptent `page`, `par_page` (1 à 100), `tri` (`nom`, `-created_at`…) et `q` (recherche).

### Public

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `/sanctum/csrf-cookie` (hors préfixe) | Dépose le cookie `XSRF-TOKEN` (à appeler avant toute requête mutative) |
| POST | `auth/login` | Connexion (comptes actifs et confirmés uniquement) |
| POST | `auth/logout` | Déconnexion |
| GET | `me` | Utilisateur connecté |
| PUT | `me/password` | Changement du mot de passe |
| POST | `auth/forgot-password` | Envoi d'un lien de réinitialisation |
| POST | `auth/reset-password` | Réinitialisation avec le jeton reçu |
| GET | `auth/verify-email/{id}/{hash}` | Lien signé de confirmation d'adresse |
| POST | `auth/email/resend` | Renvoi du lien de confirmation |
| POST | `auth/register` | Inscription d'un étudiant (INE, e-mail, nom, prénom, mot de passe) |
| POST | `auth/register-company` | Demande de compte d'une entreprise (rattachée à un département) |
| GET | `etablissement`, `etablissement/logo` | Identité de l'établissement (nom, logo, année ouverte) |
| GET | `references/departements` | Départements (formulaire entreprise) |

### Tout utilisateur connecté

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `notifications`, `notifications/compteur` | Notifications internes, nombre de non lues |
| PATCH | `notifications/{id}/lue` · POST `notifications/tout-lire` | Marquer comme lu |
| GET | `references/instituts`, `filieres`, `classes`, `laboratoires` | Listes pour les menus déroulants |

### Étudiants : équipes

Règles (reprises de la v1) : année universitaire ouverte, étudiants de la même classe, une seule équipe par
étudiant et par année, taille maximale fixée par le département pour le type de projet (4 par défaut).
Le chef d'équipe agit au nom de l'équipe ; il peut transmettre son rôle à un autre membre.

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET · POST | `equipes` | Mes équipes · créer une équipe (on en devient le chef) |
| GET · PATCH · DELETE | `equipes/{id}` | Voir · renommer · dissoudre (chef) |
| PUT | `equipes/{id}/chef` | Désigner un autre membre comme chef (chef) |
| GET | `equipes/{id}/invitables` | Camarades de classe sans équipe (chef) |
| POST · DELETE | `equipes/{id}/invitations`, `equipes/{id}/invitations/{membre}` | Inviter · annuler une invitation (chef) |
| DELETE | `equipes/{id}/membres/{membre}` | Retirer un membre (chef) |
| POST | `equipes/{id}/quitter` | Quitter l'équipe (membre) |
| GET · POST | `invitations`, `invitations/{id}/reponse` | Invitations reçues · accepter ou refuser |
| GET | `me/tableau-de-bord` | Tableau de bord personnel (état du projet, activité récente…) |

### Chef de département (ou administrateur)

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `equipes/departement` | Équipes du département (l'admin peut filtrer par `departement_id`) |
| GET | `demandes-entreprises` | Demandes de compte entreprise de son département |
| POST | `demandes-entreprises/{id}/valider` · `refuser` | Décision (motif obligatoire pour un refus) |

### Administrateur (`admin/…`)

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `admin/tableau-de-bord` | Indicateurs, comptes en attente, activité récente |
| GET/PUT | `me/mot-de-passe-par-defaut` | Mot de passe par défaut des comptes créés (jamais renvoyé) |
| PUT | `admin/etablissement` · POST `admin/etablissement/logo` | Réglages et logo de l'établissement |
| CRUD | `admin/instituts`, `admin/departements`, `admin/filieres`, `admin/classes`, `admin/laboratoires`, `admin/annees-academiques` | Organisation |
| PUT | `admin/departements/{id}/chef` | Désigner le chef (affectation datée) |
| PUT | `admin/departements/{id}/regles` | Taille maximale des équipes (PFA, PFE) |
| PUT | `admin/laboratoires/{id}/responsables` | Responsables d'un laboratoire |
| POST | `admin/annees-academiques/{id}/ouvrir` · `cloturer` | Une seule année ouverte à la fois |
| CRUD | `admin/etudiants-autorises` | Liste officielle des étudiants |
| POST | `admin/etudiants-autorises/imports` | Étape 1 : analyse d'un fichier JSON, CSV ou XLSX (aperçu) |
| POST | `admin/etudiants-autorises/imports/{id}/confirmer` | Étape 2 : enregistrement |
| GET | `admin/etudiants-autorises/modeles/{json,csv,xlsx}` | Modèles vierges |
| CRUD | `admin/comptes` · GET `admin/comptes/compteurs` | Comptes (filtres `profil`, `statut`, `departement_id`) |
| PATCH | `admin/comptes/{id}/statut` · POST `admin/comptes/{id}/invitation` | Activer/désactiver, renvoyer l'invitation |
| GET | `admin/journal-audit`, `admin/journal-audit/filtres`, `admin/journal-audit/export?format=csv\|xlsx` | Journal lisible, filtres, export |

### Liste officielle : format des fichiers

- **JSON** : `{"institut": {"nom": "…", "departements": [{"nom": "…", "classes": [{"nom": "…", "etudiants": [{"INE": "…", "email": "…"}]}]}]}}`
- **CSV / Excel** : une ligne par étudiant, première ligne `institut, departement, classe, INE, email` (séparateur `;` ou `,`).

Les départements, classes et instituts absents sont créés à la confirmation. Un étudiant déjà inscrit
mais en attente d'activation est activé automatiquement si son couple INE + e-mail apparaît dans l'import.

Les erreurs sont toujours en JSON : `{ "message": "…", "code": "…" }`. Codes principaux :
`IDENTIFIANTS_INVALIDES`, `COMPTE_NON_CONFIRME`, `COMPTE_EN_ATTENTE_ACTIVATION`, `COMPTE_DESACTIVE`,
`COMPTE_VERROUILLE` (423, avec `reessayer_dans`), `CHANGEMENT_MOT_DE_PASSE_REQUIS`, `JETON_INVALIDE`,
`LIEN_INVALIDE`, `NON_AUTHENTIFIE` (401), `VALIDATION` (422, avec `errors`), `TROP_DE_TENTATIVES` (429),
`SESSION_EXPIREE` (419), `MOT_DE_PASSE_PAR_DEFAUT_EXPIRE`, `MOT_DE_PASSE_PAR_DEFAUT_ABSENT`, `CONFLIT` (409), `FICHIER_INVALIDE`.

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
