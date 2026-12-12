# Déployer EPOTracer sur Render (plan gratuit)

Ce guide met EPOTracer en ligne gratuitement :

| Rôle | Service | Pourquoi |
| --- | --- | --- |
| Application (interface + API) | **Render**, service web Docker gratuit | Un seul conteneur sert l'interface et l'API sur la même adresse. |
| Base de données | **Neon**, PostgreSQL gratuit | La base gratuite de Render est supprimée au bout de 30 jours ; celle de Neon n'expire pas. |
| Fichiers (documents, logos, exports) | **Supabase Storage**, compatible S3 | Le disque de Render est effacé à chaque redéploiement. |
| E-mails | **Brevo**, par son API HTTPS | Render gratuit bloque le SMTP (ports 25, 465 et 587). |
| Réveil | **UptimeRobot** | Render endort le service après 15 minutes sans visite. |

Aucun secret n'est écrit dans le dépôt. Chaque clé se colle une seule fois, dans le tableau de bord
Render.

---

## 1. Neon : la base de données

1. Sur https://console.neon.tech, cliquez sur **New Project**.
   - Nom : `epotracer`.
   - Version de PostgreSQL : 17 ou plus récente.
   - Région : **AWS Europe Central 1 (Frankfurt)**, la même zone que le service Render.
2. Une fois le projet créé, cliquez sur **Connect**.
   - Base : `neondb`.
   - **Décochez « Connection pooling »** : Laravel et ses migrations ont besoin de la connexion directe,
     dont l'adresse ne contient pas `-pooler`.
   - Copiez la chaîne de connexion, de la forme
     `postgresql://utilisateur:motdepasse@ep-xxxx.eu-central-1.aws.neon.tech/neondb?sslmode=require`.
   - Elle doit se terminer par `?sslmode=require` : la connexion est alors chiffrée.
   - Cette chaîne est la variable **`DATABASE_URL`**.

Les tables sont créées automatiquement au premier démarrage de l'application (`migrate --force`).

## 2. Supabase Storage : les fichiers

1. Sur https://supabase.com/dashboard, cliquez sur **New project**.
   - Nom : `epotracer`.
   - Région : **Central EU (Frankfurt)**.
   - Le mot de passe de la base Supabase n'est pas utilisé.
2. Menu **Storage** → **New bucket**.
   - Nom : `epotracer`.
   - Laissez **« Public bucket » décoché** : les fichiers restent privés et ne sont servis que par l'API,
     après vérification des droits.
3. **Project Settings** → **Storage**, section **S3 Connection** :
   - activez la connexion S3 si besoin ;
   - **Endpoint** → variable **`AWS_ENDPOINT`**, par exemple
     `https://<ref>.storage.supabase.co/storage/v1/s3` ;
   - **Region** → variable **`AWS_DEFAULT_REGION`**, par exemple `eu-central-1`.
4. Même page, **S3 Access Keys** → **New access key** :
   - **Access key ID** → **`AWS_ACCESS_KEY_ID`** ;
   - **Secret access key** → **`AWS_SECRET_ACCESS_KEY`**. Elle ne s'affiche qu'une fois.

## 3. Brevo : les e-mails

1. **SMTP & API** → onglet **API keys** → **Generate a new API key**. La clé, qui commence par
   `xkeysib-`, est la variable **`BREVO_API_KEY`**. Ce n'est pas la clé SMTP (`xsmtpsib-`).
2. **Senders, domains & dedicated IPs** : l'adresse d'expédition doit être vérifiée. C'est la variable
   **`MAIL_FROM_ADDRESS`**.
3. **Security** → **Authorised IPs** : l'adresse IP de Render change. Désactivez le blocage des adresses
   inconnues pour les clés API, sinon Brevo refuse les envois.
4. Avec votre propre domaine, publiez les enregistrements SPF, DKIM et DMARC proposés par Brevo, pour
   ne pas finir dans les indésirables.

## 4. Render : le service

Le dépôt contient un `render.yaml` (« Blueprint ») qui décrit le service.

1. Sur https://dashboard.render.com, cliquez sur **New** → **Blueprint**.
2. Connectez GitHub si besoin, puis choisissez le dépôt **`goodDieu/EPOTracer`**, branche `main`.
3. Render affiche le service `epotracer` (Docker, plan Free, Francfort). Renseignez les variables
   demandées :

| Variable | Valeur |
| --- | --- |
| `DATABASE_URL` | chaîne de connexion directe Neon (étape 1) |
| `BREVO_API_KEY` | clé API Brevo (étape 3) |
| `MAIL_FROM_ADDRESS` | expéditeur vérifié dans Brevo |
| `AWS_ACCESS_KEY_ID` | Supabase, Access key ID (étape 2) |
| `AWS_SECRET_ACCESS_KEY` | Supabase, Secret access key (étape 2) |
| `AWS_DEFAULT_REGION` | Supabase, Region, par exemple `eu-central-1` |
| `AWS_ENDPOINT` | Supabase, Endpoint S3 |
| `INITIAL_ADMIN_EMAIL` | adresse du premier administrateur |
| `INITIAL_ADMIN_PASSWORD` | mot de passe provisoire du premier administrateur : 12 caractères au moins, avec lettres, chiffres et symboles |
| `INITIAL_ADMIN_NOM` / `INITIAL_ADMIN_PRENOM` | nom et prénom du premier administrateur |

`APP_KEY` est générée par Render. `APP_NAME`, `MAIL_FROM_NAME`, `AWS_BUCKET`, `DB_CONNECTION=pgsql` et les
pilotes de session, de cache et de file d'attente (`database`) sont déjà remplis.
L'adresse publique (`https://epotracer.onrender.com`, ou une variante si ce nom est pris) est détectée
automatiquement.

4. Cliquez sur **Apply**. La première construction prend 5 à 10 minutes : installation, build de
   l'interface, image PHP.
5. Dans l'onglet **Logs**, vérifiez au démarrage :
   - `Running migrations` puis la liste des tables ;
   - `Premier administrateur créé : a***@…` ;
   - `success: nginx entered RUNNING state`, puis `file-attente` et `planificateur`.
6. Ouvrez l'adresse du service. La page de connexion s'affiche.

### Première connexion

1. Connectez-vous avec `INITIAL_ADMIN_EMAIL` et `INITIAL_ADMIN_PASSWORD`. L'application impose
   aussitôt un nouveau mot de passe.
2. Dans Render, **Environment**, supprimez ensuite `INITIAL_ADMIN_PASSWORD` : il ne sert plus. Tant
   qu'un administrateur existe, aucun autre n'est créé au démarrage.
3. Dans **Établissement**, renseignez l'établissement et le logo, puis faites
   **« Tester l'envoi d'e-mail »**.
4. Dans **Organisation**, ouvrez l'année universitaire, puis créez les départements, les filières et
   les classes.

Les données de démonstration ne sont **jamais** chargées en production : leurs comptes partagent un mot
de passe connu.

## 5. UptimeRobot : garder le service éveillé

Sans visite pendant 15 minutes, Render endort le service. Le réveil prend environ 1 minute, et la file
d'e-mails comme les tâches planifiées sont à l'arrêt pendant le sommeil.

1. Sur https://uptimerobot.com, cliquez sur **Add New Monitor**.
2. Type **HTTP(s)**, URL : `https://<votre-service>.onrender.com/up`, intervalle : **5 minutes**.

Les 750 heures gratuites par mois de Render suffisent pour un service allumé en continu.

## Mode démonstration (jury, présentations)

Le jeu de démonstration (organisation de l'EPO, enseignants, étudiants, équipes, sujets, projet en cours avec sa
liste d'achat en attente du CSAF, stock étiqueté, projets antérieurs, entreprise partenaire…) peut être chargé
sur le site en ligne. Tous les comptes reçoivent une **adresse alias d'une seule vraie boîte** : les e-mails de
la démonstration (invitations, confirmations, notifications) arrivent tous au même endroit.

1. Dans Render, onglet **Environment**, renseignez :
   - `DEMO_AUTORISEE` = `true` ;
   - `DEMO_EMAIL` = votre boîte Gmail, par exemple `ma.boite@gmail.com`. Les comptes deviennent
     `ma.boite+admin@gmail.com`, `ma.boite+etudiant@gmail.com`, `ma.boite+enseignant@gmail.com`,
     `ma.boite+csaf@gmail.com`, `ma.boite+labo@gmail.com`, `ma.boite+entreprise@gmail.com`, et
     `ma.boite+prenom.nom@gmail.com` pour les autres ;
   - `DEMO_PASSWORD` = le mot de passe commun des comptes de démonstration (12 caractères au moins, jamais affiché).
2. Enregistrez : le service redémarre et charge la démonstration **une seule fois**. Les journaux indiquent
   « Jeu de démonstration chargé ». Aucun e-mail n'est envoyé pendant le chargement.
3. La page de connexion affiche alors **« Comptes de démonstration »** : un clic remplit l'adresse, il ne reste
   qu'à taper le mot de passe.

Sécurités :
- rien n'est chargé si la base contient déjà de vraies données (sujets, équipes, stock, projets antérieurs) ;
- en production, le mot de passe de développement est refusé ;
- pour désactiver le mode démonstration, remettez `DEMO_AUTORISEE` à `false` (la liste des comptes disparaît
  de la page de connexion).

**Repartir d'une démonstration propre, sans console (recommandé)** : dans Render, onglet **Environment**,
ajoutez `DEMO_REINITIALISER` avec une valeur libre, par exemple `jury-16-12`, puis **Save, rebuild and deploy**.
Au démarrage, la base est **entièrement effacée** (comptes compris), le premier administrateur (`INITIAL_ADMIN_*`)
recréé et la démonstration rechargée, sans aucun e-mail. Les journaux affichent :
« Réinitialisation de la démo demandée (valeur « jury-16-12 ») : base effacée puis démo chargée ».

- Une seule fois par valeur : les redémarrages suivants (fréquents sur le plan gratuit) affichent « déjà effectuée »
  et n'effacent rien. Vous pouvez laisser la variable ou la supprimer ; pour recommencer, changez sa valeur.
- Refusée, sans rien effacer, si `DEMO_AUTORISEE` n'est pas `true`, si `DEMO_PASSWORD` manque, ou si
  `INITIAL_ADMIN_EMAIL` / `INITIAL_ADMIN_PASSWORD` manquent (sinon plus personne ne pourrait administrer le site).

**Autre méthode, depuis votre PC**, dans `api/`, créez un fichier
`.env.render` (jamais versionné) en recopiant depuis Render : `DATABASE_URL`, `FICHIERS_DISK=s3` et les `AWS_*`,
`DEMO_AUTORISEE`, `DEMO_EMAIL`, `DEMO_PASSWORD`, `INITIAL_ADMIN_*`, plus `APP_ENV=production` et `MAIL_MAILER=log`.
Puis lancez :

```bash
php artisan app:demo --reinitialiser --env=render
```

**Attention : `--reinitialiser` efface toute la base** (comptes compris) avant de recharger la démonstration et
le premier administrateur (`INITIAL_ADMIN_*`).

## Mises à jour

Chaque `git push` sur `main` redéploie automatiquement :

1. Render reconstruit l'image.
2. Les nouvelles migrations s'appliquent au démarrage.
3. Les caches de configuration sont régénérés.

## Dépannage

| Symptôme | Cause probable et solution |
| --- | --- |
| Première page très lente | Réveil du service (environ 1 minute). Vérifiez le moniteur UptimeRobot. |
| `APP_KEY manquante` dans les logs | La variable `APP_KEY` a été supprimée : recréez-la avec **Generate**. |
| `near "OR": syntax error (Connection: sqlite…)` | L'application n'utilisait pas PostgreSQL (déploiement antérieur au correctif). `DB_CONNECTION=pgsql` est désormais fixé dans l'image et dans `render.yaml` ; redéployez. |
| `Base de données non configurée` au démarrage | `DATABASE_URL` est vide : collez la chaîne de connexion directe Neon. |
| Erreur de connexion à la base | `DATABASE_URL` incomplète, ou chaîne « pooled » : reprenez la chaîne directe se terminant par `?sslmode=require`. |
| « Clé API refusée » au test d'e-mail | Mauvaise `BREVO_API_KEY` (clé SMTP au lieu de la clé API), ou adresses IP inconnues bloquées dans Brevo. |
| « Expéditeur refusé » | `MAIL_FROM_ADDRESS` n'est pas vérifiée dans Brevo. |
| Dépôt de document en erreur | Variables `AWS_*` erronées, ou bucket `epotracer` absent ou mal nommé dans Supabase. |
| Connexion impossible (« La connexion doit se faire depuis l'application EPOTracer ») | Vous utilisez une autre adresse que celle de Render, par exemple un domaine personnalisé : ajoutez `APP_URL=https://votre-domaine`. |
| Voir les erreurs | Onglet **Logs** de Render : l'application écrit son journal sur la sortie d'erreur. |

**Lancer une commande** (par exemple `php artisan app:test-mail vous@exemple.bf`) : onglet **Shell**
du service. Il n'est disponible que sur les plans payants. Sur le plan gratuit, utilisez le bouton
« Tester l'envoi d'e-mail » de l'écran Établissement.

## Limites du plan gratuit

| Service | Limite |
| --- | --- |
| Render | 512 Mo de mémoire, mise en veille après 15 minutes, 750 heures par mois, pas de SMTP |
| Neon | 0,5 Go de données, mise en veille de la base après quelques minutes (réveil en environ 1 seconde) |
| Supabase Storage | 1 Go de fichiers ; projet mis en pause après 7 jours sans activité (UptimeRobot n'y suffit pas : redémarrez-le depuis le tableau de bord si besoin) |
| Brevo | 300 e-mails par jour |

Pour un usage réel par tout un établissement, le plan Starter de Render (environ 7 $ par mois) supprime
la mise en veille et réautorise le SMTP.
