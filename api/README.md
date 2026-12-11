# EPOTracer : API (v2)

API REST d'EPOTracer, la plateforme de suivi des projets tutorés (PFA et PFE) : équipes, sujets et fiches,
suivi des projets, achats et matériel de laboratoire, entreprises partenaires, rapports.
Construite avec **Laravel 13** et **PostgreSQL 18** ; l'interface est la SPA du dépôt voisin `../spa`.

## Ce que fait l'application

| Acteur | Fonctions principales |
| --- | --- |
| Étudiant | Équipe (invitations, chef), idées et choix d'un sujet, réunions et comptes rendus, documents, fiche de passation, exploration du stock et réservations, liste d'achat, bon de remise, défauts, projets antérieurs |
| Enseignant | Sujets (fiche conforme au modèle, versions, export PDF/Word), encadrement, équipes encadrées, rencontres et examen des comptes rendus, rapports à lire, confirmation du prototype, matériel emprunté |
| Chef de département | Validation des sujets, affectation exceptionnelle, échéances, soutenances et jury, laboratoire des projets, parrainages, partage des livrables, signalements, dépenses du département |
| CSAF | Budgets des équipes, listes d'achat (amendement, décision ligne par ligne, rejet), transmission au laboratoire, rapports d'approvisionnement |
| Responsable de laboratoire | Catalogue, composants et consommables, import, étiquettes, inventaires physiques, défauts, approvisionnements, remises et restitutions |
| Entreprise | Propositions de sujets et cahier des charges, projets à parrainer, projets suivis, livrables partagés, évaluations |
| Administration | Comptes, liste officielle des étudiants, organisation, établissement, grilles d'évaluation, journal d'audit |

Chaque profil exporte les listes de son périmètre en **Excel, CSV ou PDF** (en-tête de l'établissement).

## Prérequis

| Outil | Version |
| --- | --- |
| PHP | 8.4 (extensions `pdo_pgsql`, `intl`, `mbstring`, `gd`, `zip`) |
| Composer | 2.8+ |
| PostgreSQL | 18 |

## 1. Créer la base de données

Le script [`scripts/create-database.sql`](scripts/create-database.sql) crée le rôle applicatif
`epotracer_v2` (sans droits d'administration) et les bases `epotracer_v2` (développement) et
`epotracer_v2_test` (tests). Il est idempotent et ne supprime jamais rien ; le mot de passe est passé en
variable, il n'est jamais écrit dans le script.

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
php artisan migrate --seed  # --seed crée le jeu de démonstration (hors production)
php artisan app:create-admin   # administrateur réel, mot de passe saisi de façon masquée
```

### Mettre à jour une installation existante

```bash
php artisan migrate
php artisan db:seed   # développement uniquement : complète le jeu de démonstration sans doublons
```

Pour repartir d'un jeu de démonstration neuf (efface toutes les données) : `php artisan migrate:fresh --seed`.

## 3. Lancer

```bash
php artisan serve        # API : http://localhost:8000
php artisan queue:work   # exports volumineux et notifications (file « database »)
php artisan schedule:work   # tâches planifiées : expiration horaire des réservations de stock
```

Lancez ensuite la SPA (`npm run dev` dans `../spa`) et ouvrez http://localhost:5173. Le serveur Vite relaie
`/api` et `/sanctum` vers l'API : la SPA et l'API partagent la même origine et le cookie de session.

En production, remplacez `queue:work` et `schedule:work` par un superviseur (systemd, Supervisor) et une
entrée cron `* * * * * php /chemin/artisan schedule:run`.

En développement, les e-mails sont écrits dans `storage/logs/laravel.log` (`MAIL_MAILER=log`).
Pour un envoi réel, voir « Envoi des e-mails avec Brevo (SMTP) » ci-dessous.

## Comptes de démonstration (développement uniquement)

> ⚠️ Créés uniquement hors production (`DemoSeeder`). Ne les utilisez jamais sur un serveur public.

Mot de passe commun : `DEMO_PASSWORD` dans `.env` (par défaut **`Demo-EPOTracer-2026!`**).

| Profil | E-mail |
| --- | --- |
| Administrateur | `admin@epotracer.local` |
| Étudiant (Les Bâtisseurs) | `etudiant@epotracer.local` |
| Étudiante, cheffe de l'équipe Solaire Connect | `aicha.sawadogo@etu.epo.bf` (membre : `ousmane.compaore@etu.epo.bf`) |
| Enseignant, chef du département Génie Informatique | `enseignant@epotracer.local` |
| Enseignante encadrante | `awa.traore@epo.bf` |
| CSAF | `csaf@epotracer.local` |
| Responsable de laboratoire | `labo@epotracer.local` |
| Entreprise (Faso Tech) | `entreprise@epotracer.local` |

Le jeu de démonstration reproduit l'École Polytechnique de Ouagadougou et couvre chaque parcours :
organisation (instituts, départements et chefs, filières, classes, trois années dont 2025-2026 ouverte),
liste officielle, comptes dans chaque état, trois équipes, sujets à chaque étape (catalogue, évaluation,
brouillon), un projet en cours (Solaire Connect) avec échéances, rencontre et compte rendu soumis,
cahier des charges déposé, soutenance planifiée, laboratoire affecté, réservations (dont un composant
réemployé), budget et liste d'achat soumise au CSAF ; un projet antérieur clôturé, publié, signalé,
parrainé et évalué par une entreprise ; le stock du laboratoire et une grille d'évaluation.

## Tests et qualité

Les tests utilisent la base PostgreSQL `epotracer_v2_test` (jamais SQLite).

```bash
php artisan test                               # tests de fonctionnalité
vendor/bin/pint --test                         # style de code
vendor/bin/phpstan analyse --memory-limit=1G   # Larastan, niveau 7
composer audit                                 # vulnérabilités connues des dépendances
```

`RoutesProtegeesTest` vérifie automatiquement que toute route exige une session (hors liste publique
explicite) et qu'un étudiant n'obtient aucune réponse réussie hors de son espace. Hors production, Eloquent
est en mode strict : un chargement paresseux (requêtes N+1) fait échouer les tests.

Les erreurs sont toujours en JSON : `{ "message": "…", "code": "…" }`. Codes principaux :
`IDENTIFIANTS_INVALIDES`, `COMPTE_NON_CONFIRME`, `COMPTE_EN_ATTENTE_ACTIVATION`, `COMPTE_DESACTIVE`,
`COMPTE_VERROUILLE` (423, avec `reessayer_dans`), `CHANGEMENT_MOT_DE_PASSE_REQUIS`, `JETON_INVALIDE`,
`LIEN_INVALIDE`, `NON_AUTHENTIFIE` (401), `ACCES_REFUSE` (403), `INTROUVABLE` (404), `VALIDATION` (422, avec
`errors`), `CONFLIT` (409, règle métier non respectée), `TROP_DE_TENTATIVES` (429), `SESSION_EXPIREE` (419),
`FICHIER_INVALIDE`.

## Routes (préfixe `/api/v1`)

La liste complète, avec ses contrôles, s'obtient par `php artisan route:list --path=api`. Par domaine :

| Domaine | Routes principales |
| --- | --- |
| Public | `auth/login`, `auth/register`, `auth/register-company`, `auth/forgot-password`, `auth/reset-password`, `auth/email/resend`, `auth/verify-email/{id}/{hash}`, `etablissement`, `etablissement/logo`, `references/departements` |
| Compte | `me`, `me/password`, `me/mot-de-passe-par-defaut`, `me/tableau-de-bord`, `notifications/*`, `auth/logout` |
| Équipes | `equipes`, `equipes/{id}` (chef, invitations, membres, quitter), `invitations`, `equipes/departement` |
| Sujets et projets | `sujets` (soumettre, historique, export PDF/Word, choisir, évaluation, avis, décision, affectation exceptionnelle, encadrement, cahier des charges), `projets`, `projets/anterieurs`, `projets/{id}` |
| Suivi | `echeances`, `soutenances`, `rencontres` (report, annulation, présences, compte rendu, examen), `projets/{id}/documents`, `documents/{id}/telechargement|avis`, `rapports`, `projets/{id}/passation|publication|signalements`, `signalements` |
| Stock et laboratoire | `stock/*` (catalogue, catégories, modèles, composants, import, étiquettes, lots), `inventaires`, `defauts`, `approvisionnements`, `lignes-approvisionnement/{id}` |
| Matériel du projet | `projets/{id}/laboratoire|stock-disponible|reservations|fin-exploration|aucun-achat|materiel|remise|restitution`, `reservations`, `remises`, `lignes-remise/{id}` (alternatives, achat personnel), `alternatives/{id}/reponse`, `materiel-emprunte` |
| Achats | `projets/{id}/listes-achat|budget`, `listes-achat` (lignes, soumission, amendement, décision, transmission), `budgets`, `equipes/{id}/budget`, `departement/depenses`, `rapports-approvisionnement` |
| Entreprises | `entreprise/projets-disponibles|projets-parraines|documents`, `projets/{id}/parrainage`, `demandes-parrainage`, `documents/{id}/acces-entreprise`, `grilles-evaluation`, `projets/{id}/evaluations|evaluation`, `demandes-entreprises` |
| Rapports | `rapports/types`, `exports`, `exports/{id}/telechargement` |
| Administration | `admin/…` : établissement, instituts, départements (règles, chef), filières, classes, laboratoires, années universitaires, liste officielle (import), comptes, journal d'audit |

## Liste officielle : format des fichiers

- **JSON** : `{"institut": {"nom": "…", "departements": [{"nom": "…", "filieres": [{"nom": "…", "classes": [{"nom": "…", "etudiants": [{"INE": "…", "email": "…"}]}]}]}]}}` (l'ancien format, classes directement sous le département, reste lu)
- **CSV / Excel** : une ligne par étudiant, première ligne `institut, departement, filiere, classe, INE, email` (séparateur `;` ou `,`).
- **Classe** : une classe appartient à une filière (Département → Filière → Classe) et son nom n'est unique que dans
  sa filière. Sans colonne filière, la classe n'est acceptée que si son nom désigne une seule classe du département ;
  sinon la ligne est refusée avec un message clair (« ambiguë » ou « filière manquante »).

Les départements, filières, classes et instituts absents sont créés à la confirmation. Un étudiant déjà inscrit
mais en attente d'activation est activé automatiquement si son couple INE + e-mail apparaît dans l'import.

Les erreurs sont toujours en JSON : `{ "message": "…", "code": "…" }`. Codes principaux :
`IDENTIFIANTS_INVALIDES`, `COMPTE_NON_CONFIRME`, `COMPTE_EN_ATTENTE_ACTIVATION`, `COMPTE_DESACTIVE`,
`COMPTE_VERROUILLE` (423, avec `reessayer_dans`), `CHANGEMENT_MOT_DE_PASSE_REQUIS`, `JETON_INVALIDE`,
`LIEN_INVALIDE`, `NON_AUTHENTIFIE` (401), `VALIDATION` (422, avec `errors`), `TROP_DE_TENTATIVES` (429),
`SESSION_EXPIREE` (419), `MOT_DE_PASSE_PAR_DEFAUT_EXPIRE`, `MOT_DE_PASSE_PAR_DEFAUT_ABSENT`, `CONFLIT` (409), `FICHIER_INVALIDE`.

## Envoi des e-mails avec Brevo (SMTP)

> **Hébergeur qui bloque le SMTP (Render gratuit) :** utilisez l'API HTTPS de Brevo avec
> `MAIL_MAILER=brevo` et `BREVO_API_KEY` (Brevo > SMTP & API > API keys). Les gabarits et la file
> d'attente restent les mêmes. Le logo est alors chargé depuis `APP_URL/courriels/logo.jpeg`.
> Voir [docs/DEPLOIEMENT_RENDER.md](../docs/DEPLOIEMENT_RENDER.md).

EPOTracer envoie ses e-mails par le relais SMTP de Brevo. Aucun identifiant n'est écrit dans le code :
tout se règle dans `api/.env`, qui n'est jamais commité.

### 1. Côté Brevo

- **Paramètres > SMTP & API > onglet SMTP** : notez l'**identifiant** SMTP et générez une **clé SMTP**.
  C'est cette clé qu'il faut utiliser, pas une clé API ni le mot de passe du compte Brevo.
- **Expéditeurs, domaines et IP dédiées** : l'adresse d'expédition doit être un expéditeur ou un domaine
  **vérifié**, sinon Brevo refuse l'envoi.
- Avec votre propre domaine, publiez les enregistrements **SPF**, **DKIM** et **DMARC** proposés par Brevo :
  sans eux, les e-mails risquent de finir en indésirables.

### 2. Dans `api/.env`

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_SCHEME=smtp
MAIL_REQUIRE_TLS=true
MAIL_USERNAME=          # identifiant SMTP Brevo
MAIL_PASSWORD=          # clé SMTP Brevo
MAIL_FROM_ADDRESS=      # expéditeur vérifié dans Brevo
MAIL_FROM_NAME="EPOTracer"
# Facultatif
MAIL_REPLY_TO_ADDRESS=
MAIL_REPLY_TO_NAME="EPOTracer"
MAIL_EHLO_DOMAIN=
MAIL_TIMEOUT=20
```

Le port 587 passe en chiffré par STARTTLS. `MAIL_REQUIRE_TLS=true` interdit tout envoi en clair :
si le chiffrement n'aboutit pas, l'envoi échoue. Pour le port 465, mettez `MAIL_SCHEME=smtps`.

### 3. Recharger, lancer la file et tester

```bash
php artisan config:clear
php artisan queue:work
php artisan app:test-mail vous@exemple.bf
```

> **Important :** `queue:work` garde en mémoire la configuration et le code chargés à son démarrage.
> Après toute modification du `.env` ou toute mise à jour du code, lancez `php artisan queue:restart`,
> puis relancez `php artisan queue:work` s'il ne tourne pas sous un superviseur. Sinon, les e-mails
> continuent de partir avec l'ancienne configuration, par exemple vers `storage/logs/laravel.log`.

`app:test-mail` envoie immédiatement un e-mail de test, sans passer par la file : un test réussi ne
garantit donc pas que le worker de la file utilise déjà la nouvelle configuration. La commande affiche la configuration, sans la clé,
puis la réussite ou l'erreur SMTP, accompagnée d'un conseil : identifiants refusés, expéditeur non vérifié,
serveur injoignable ou problème de chiffrement. L'administrateur dispose du même test dans
**Établissement > Tester l'envoi d'e-mail**. Ce test est limité à 5 envois par 10 minutes et inscrit au
journal d'audit.

### Fonctionnement

- **File d'attente** : tous les e-mails partent par la file d'attente (`QUEUE_CONNECTION=database`), après
  l'enregistrement en base, jamais pendant la requête HTTP. Sans `php artisan queue:work`, ils attendent dans
  la table `jobs`.
- **Échecs** : 5 tentatives sont espacées de 1 min, 5 min, 15 min puis 1 h. Un envoi qui échoue encore va
  dans `failed_jobs` et dans `storage/logs/laravel.log`, sans identifiant ni clé.
  `php artisan queue:retry all` relance ces envois.
- **E-mails toujours envoyés** :
  - création de compte par l'administration (sans mot de passe, validité de 7 jours) ;
  - confirmation d'adresse (lien valable 24 h) ;
  - inscription en attente d'activation ;
  - compte activé ;
  - réinitialisation du mot de passe ;
  - alerte « mot de passe modifié » ;
  - décision sur un compte entreprise.
- **Copies des notifications** : les autres notifications (équipes, sujets, encadrement, réunions, rapports,
  achats, remises, parrainages, exports…) sont envoyées par e-mail seulement si l'utilisateur coche
  « copie par e-mail » dans **Préférences**.
- **Gabarits** : `resources/views/vendor/mail` (thème `epotracer.css`) et
  `resources/views/vendor/notifications/email.blade.php`. Le logo est joint à l'e-mail : il s'affiche même si
  l'application n'est pas accessible depuis Internet.
- **Aperçus** : `php artisan app:apercus-courriels` enregistre un aperçu HTML et un aperçu texte de chaque
  e-mail dans `docs/courriels/` (captures dans `docs/courriels/captures/`). En environnement local, la page
  `/dev/courriels` de l'API affiche les mêmes aperçus.

## Sécurité

- Session Sanctum par cookie `HttpOnly`, `SameSite=Lax`, protection CSRF ; toute route hors liste publique exige
  une session, l'autorisation passe par des politiques (Policies) et des portes (Gates).
- Mots de passe : 12 caractères minimum, lettres, chiffres et symboles, refusés s'ils figurent dans une fuite connue.
- Limitation de débit des routes publiques et des exports, verrouillage temporaire du compte après 5 échecs.
- Fichiers (documents, cahiers des charges, exports) en stockage privé, type contrôlé sur le contenu, taille
  limitée, téléchargement soumis aux droits ; l'entreprise ne lit que les livrables qui lui sont ouverts.
- Écritures concurrentes (stock, lots, budgets, inventaires, décisions) protégées par verrous de ligne et verrous
  consultatifs PostgreSQL, et par des contraintes en base (index uniques partiels, contrôles `CHECK`).
- En-têtes de sécurité (CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, HSTS en production).
- Journal d'audit `journal_audit` en ajout seul (modifications refusées par le modèle **et** par la base) ;
  chaque écriture sensible y est tracée.

## Installer chez un autre établissement

EPOTracer n'est lié à aucun établissement : nom, sigle, ministère, pays, devise et logo se règlent dans
l'application. Pour une nouvelle installation :

1. **Serveur** : PHP 8.4, PostgreSQL 18, un serveur web (Nginx ou Apache) qui sert `public/` de l'API et le
   dossier `dist/` de la SPA sur **le même domaine** (l'API sous `/api` et `/sanctum`), en HTTPS.
2. **Base** : créez le rôle et la base avec `scripts/create-database.sql` (changez les noms si besoin).
3. **Configuration** (`.env`) : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` et `FRONTEND_URL` (adresse
   publique), `SANCTUM_STATEFUL_DOMAINS` et `SESSION_DOMAIN` (votre domaine), `SESSION_SECURE_COOKIE=true`,
   identifiants PostgreSQL, serveur d'envoi de courriel (`MAIL_*`), `QUEUE_CONNECTION=database`.
   Générez une clé propre : `php artisan key:generate`.
4. **Schéma, sans données de démonstration** : `php artisan migrate --force` (n'utilisez pas `--seed` en
   production : le jeu de démonstration refuse de s'y exécuter).
5. **Premier administrateur** : `php artisan app:create-admin`.
6. **Tâches de fond** : un processus `php artisan queue:work` supervisé et le cron `schedule:run`.
7. **Paramétrage dans l'application** (compte administrateur) :
   - *Établissement* : nom, sigle, ministère, secrétariat, direction, pays, devise, ville, logo (repris sur les
     fiches de sujet et les exports PDF), adresse d'expédition des courriels ;
   - *Organisation* : instituts, départements (règles : taille des équipes, durée de réservation du stock) et
     leur chef, filières, classes, laboratoires et leurs responsables, année universitaire ouverte ;
   - *Liste officielle* : import des étudiants autorisés (JSON, CSV ou Excel, modèles téléchargeables) ;
   - *Utilisateurs* : comptes des enseignants, du CSAF, des responsables de laboratoire ;
   - *Grilles d'évaluation* pour les entreprises marraines ;
   - chaque chef de département fixe ensuite ses échéances.
8. **Stock initial** (responsable de laboratoire) : catégories, modèles, emplacements, puis import des
   composants existants (CSV/Excel) et impression des étiquettes.

Les libellés de l'interface sont en français (fichiers de traduction de la SPA) ; la monnaie est le franc CFA.

## Organisation du code

```
app/
  Actions/           cas d'usage métier (Auth, Comptes, Equipes, Sujets, Suivi, Laboratoire, Achats, Entreprises…)
  Enums/             états et libellés (statuts, profils, actions d'audit, codes d'erreur)
  Http/Controllers/Api/V1/   contrôleurs fins
  Http/Requests/     validation (FormRequest)
  Http/Resources/    sérialisation JSON (avec les permissions de l'utilisateur)
  Jobs/              GenererExport (exports en file d'attente)
  Models/            modèles Eloquent typés
  Policies/          autorisations (projets, sujets, équipes, administration…)
  Services/          journal d'audit, échéances, dépenses et réemploi, rapports, fiches, tableurs, code-barres
database/migrations  schéma PostgreSQL (contraintes, index partiels, déclencheurs d'ajout seul)
database/seeders     DemoSeeder (jeu de démonstration complet)
docs/AVANCEMENT.md   journal de réalisation par phase
```
