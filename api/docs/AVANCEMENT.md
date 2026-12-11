# EPOTracer v2 : avancement

Chaque phase se termine par les vérifications complètes (tests, Pint, Larastan niveau 7, ESLint, Vitest, build)
et des commits locaux. Les vérifications tournent sur une base PostgreSQL temporaire, jamais sur la base de développement.

## Phases 1 à 3 (rappel)

- **Phase 1 : Socle** : Laravel 13 + PostgreSQL 18, Sanctum en mode SPA, sécurité (en-têtes, limitation de débit,
  verrouillage), journal d'audit en ajout seul ; SPA React 19 + Vite 8 + Tailwind 4.
- **Phase 2 : Administration** : organisation de l'établissement, liste officielle (import JSON/CSV/Excel avec aperçu),
  comptes et mot de passe par défaut, inscriptions, notifications, journal lisible et exportable.
- **Phase 3 : Équipes** : équipes en cartes, invitations, chef d'équipe, taille maximale par département,
  tableau de bord étudiant ; refonte visuelle reprenant l'identité de la v1.

## Phase 4 : Sujets (9 décembre 2026)

**Fait**

- Fiche de projet unique (enseignant, entreprise, idée d'équipe) suivant le modèle officiel IGIT rubrique par rubrique :
  titre, auteur(s) automatiques, type de projet, description, objectif général, objectifs spécifiques, tâches, mots clés,
  niveau d'étude, profil cherché (filière + compétences), bibliographies numérotées.
- Listes dynamiques (ajout, suppression, réordonnancement, deux éléments au minimum), brouillon enregistré
  automatiquement, aperçu fidèle au modèle Word, puis soumission.
- Export PDF (Dompdf) et Word (PhpWord) de la fiche, avec l'en-tête ministère / logo / Burkina Faso et l'année universitaire.
- Historique toujours affiché : changements d'état, versions successives de la fiche et différences champ par champ.
- Cycle de la v1 : brouillon → soumis → en évaluation (avis des enseignants) → disponible ou refusé (motif) ;
  idée d'étudiants acceptée attribuée à son équipe ; choix exclusif d'un sujet par le chef d'équipe ;
  affectation exceptionnelle motivée par le chef de département.
- Encadrement : l'enseignant auteur devient encadrant ; un enseignant du département se propose comme encadrant ou
  co-encadrant si la place est libre ; le chef de département peut désigner un encadrant.
- Projets : création à l'attribution, historique d'états, équipes encadrées, projets antérieurs publiés et reprise
  (idée de continuation liée au projet source). La composition d'une équipe qui a un projet est figée.
- Origine affichée : « Enseignant · nom complet », « Équipe · nom », « Entreprise · raison sociale ».
- Réglages de l'établissement complétés (secrétariat, direction adjointe) pour l'en-tête de la fiche.

**Nouvelles routes** (`/api/v1`) : `GET|POST sujets`, `GET|PATCH|DELETE sujets/{id}`, `POST sujets/{id}/soumettre`,
`GET sujets/{id}/historique`, `GET sujets/{id}/export/{pdf|docx}`, `POST sujets/{id}/choisir`,
`POST sujets/{id}/evaluation`, `POST sujets/{id}/avis`, `POST sujets/{id}/decision`,
`POST sujets/{id}/affectation-exceptionnelle`, `POST|DELETE sujets/{id}/encadrement`, `PUT sujets/{id}/encadrants`,
`GET projets`, `GET projets/anterieurs`, `GET projets/{id}`.

**Vérifications** : API 119 tests (926 assertions), Pint et Larastan sans erreur ; SPA 31 tests, ESLint et build OK ;
parcours vérifiés dans le navigateur (étudiant : catalogue → choix ; enseignant : fiche → aperçu → soumission ;
chef : file de validation). 112 routes API au total.

## Phase 5 : Suivi de projet

- Échéances du département par année, nature et type de projet (le chef les fixe ou les retire) ; une échéance
  dépassée bloque l'action correspondante (ex. choix du sujet).
- Rencontres : l'étudiant les demande à son encadrant, l'enseignant les planifie ; report motivé (date initiale
  conservée), annulation motivée, clôture avec les présences ; les participants sont notifiés.
- Comptes rendus avec le cycle de la v1 : brouillon → soumis → approuvé ou modification demandée (commentaire
  obligatoire) → nouvelle version ; toutes les versions soumises sont conservées avec la décision.
- Documents du projet en stockage privé : contrôle du type réel (MIME) et de la taille (20 Mo), téléchargement
  protégé par la politique d'accès, suppression impossible après un avis ; avis des encadrants sur les rapports
  (page « Rapports à lire »).
- Soutenances : planification par le chef avec un jury (exactement un président), annulation motivée, résultat et
  note ; le projet passe à « Soutenu ».
- Fiche de passation déposée par le chef d'équipe, état du prototype confirmé par l'encadrant, puis publication
  dans la base de connaissances (projet clôturé) ; signalements des lecteurs traités par le chef ou l'administration.
- Espace projet (`/projets/{id}`) : documents, rencontres, passation, soutenance et historique.
- Tableau de bord : cartes « Rencontres » et « Prochaines échéances » alimentées (échéances, rencontres,
  soutenances) ; carte « État des projets » de l'étudiant reliée à son projet.
- Jeu de démo : échéances GI, une rencontre tenue avec compte rendu soumis, une rencontre à venir, un cahier des
  charges déposé, une soutenance planifiée et un signalement sur le projet publié.

**Nouvelles routes** (`/api/v1`) : `GET|PUT echeances`, `DELETE echeances/{id}`, `GET soutenances`,
`POST projets/{id}/soutenance`, `POST soutenances/{id}/annuler|resultat`, `GET|POST rencontres`,
`PATCH rencontres/{id}/report`, `POST rencontres/{id}/annuler|terminer`, `PUT rencontres/{id}/compte-rendu`,
`POST rencontres/{id}/compte-rendu/soumettre|examen`, `GET|POST projets/{id}/documents`,
`GET documents/{id}/telechargement`, `DELETE documents/{id}`, `POST documents/{id}/avis`, `GET rapports`,
`GET|PUT projets/{id}/passation`, `POST projets/{id}/passation/confirmation`, `POST projets/{id}/publication`,
`POST projets/{id}/signalements`, `GET signalements`, `POST signalements/{id}/traitement`, `GET references/enseignants`.

**Vérifications** : API 126 tests, Pint et Larastan sans erreur ; SPA 34 tests, ESLint et build OK ; parcours vérifiés
dans le navigateur sans erreur console (étudiante : tableau de bord, réunions, espace projet ; encadrante : examen
du compte rendu ; chef : échéances, soutenances, signalements). 141 routes API au total.

## Phase 6 : Achats et laboratoire

- Catalogue : catégories hiérarchiques (sans cycle), modèles suivis à l'unité ou par lot, prix indicatif ; emplacements
  par laboratoire ; composants (identifiant unique, origine, propriété école ou étudiant), lots de consommables et
  mouvements de stock ; import CSV/XLSX tout-ou-rien ; étiquettes PDF avec code-barres Code 128.
- Exploration du stock par l'équipe : réservations (durée fixée par le département, expiration planifiée toutes les
  heures via `reservations:expirer`), annulation motivée par le laboratoire, fin d'exploration ou « aucun achat
  nécessaire ». Le chef de département rattache le projet à un laboratoire.
- Listes d'achat : prix unitaire obligatoire, total de ligne et total de liste ; liste principale puis complémentaires ;
  soumission au CSAF dans le respect de l'échéance.
- CSAF : budget de chaque équipe (historique motivé, jamais sous les montants engagés), amendement tracé (avant/après),
  décision ligne par ligne (quantité accordée, refus motivé) avec contrôle du budget restant, rejet motivé, transmission
  au laboratoire, rapports d'approvisionnement.
- Laboratoire : commande, réception au prix réel (le matériel entre en stock et est réservé au projet acheteur) ou
  indisponibilité, rapport ; bon de remise des réservations, vérification ligne par ligne, alternatives, achats
  personnels de l'étudiant, accusé de réception de chaque membre, confirmation par le chef d'équipe ; restitution
  composant par composant (réintégré, prototype conservé, rebut, rendu au propriétaire) après la passation confirmée ;
  la publication exige la restitution.
- Inventaires physiques : « non compté » distinct de « 0 », clôture impossible tant qu'une ligne reste à compter,
  régularisation des écarts ; ajustements de lot motivés ; défauts signalés par les étudiants et traités.
- Matériel emprunté des équipes encadrées (enseignant) ; dépenses du département (chef).
- Concurrence : verrous de ligne (`lockForUpdate`) et verrous consultatifs PostgreSQL sur le stock, les lots, le budget
  et l'inventaire ; contraintes (réservation sur composant XOR lot, une affectation en cours par composant, un bon en
  préparation et un inventaire en cours au plus).
- Tableau de bord : dépense réelle (étudiant : son projet ; chef : tout le département ; CSAF : l'établissement) et taux
  de réemploi alimentés ; cartes du CSAF (listes à traiter, budgets) et du laboratoire (stock, prêts, défauts).
- Jeu de démo : stock du LEE, composants déjà utilisés par le projet antérieur (réemploi), budgets, réservations et
  liste d'achat soumise de Solaire Connect.

**Nouvelles routes** : `stock/*` (catalogue, catégories, modèles, composants, import, étiquettes, lots), `inventaires`,
`defauts`, `approvisionnements`, `lignes-approvisionnement/{id}`, `reservations`, `projets/{id}/reservations|fin-exploration|aucun-achat|laboratoire|materiel|stock-disponible|listes-achat|budget|remise|restitution`,
`listes-achat/*`, `lignes-achat/{id}`, `budgets`, `equipes/{id}/budget`, `departement/depenses`,
`rapports-approvisionnement`, `remises/*`, `lignes-remise/{id}/*`, `alternatives/{id}/reponse`, `materiel-emprunte`.

**Vérifications** : API 130 tests (1 256 assertions), Pint et Larastan sans erreur ; SPA 36 tests, ESLint et build OK ;
parcours complet vérifié dans le navigateur sans erreur console (étudiante, CSAF : validation et transmission,
laboratoire : réception, rapport et bon de remise, chef : dépenses). 212 routes API au total.

## Phase 7 : Entreprises, tableaux de bord, exports

- Entreprise : cahier des charges joint à ses sujets (stockage privé, type contrôlé), projets ouverts au parrainage
  (en réalisation ou soutenus), demande et annulation, projets parrainés avec avancement, livrables partagés.
- Chef de département : décision motivée sur les parrainages (l'acceptation refuse les autres demandes), ouverture ou
  retrait de l'accès de l'entreprise marraine, document par document. L'entreprise ne voit et ne télécharge que ces
  documents ; le budget du projet lui reste fermé.
- Grilles d'évaluation (administration) : critères, barème, poids totalisant 100 %, grille figée dès sa première
  utilisation. Évaluation par l'entreprise après la soutenance : brouillon, puis publication (note globale pondérée
  sur 20) notifiée à l'équipe et à l'encadrement, visible dans l'espace projet.
- Rapports et exports : treize rapports (projets, équipes, sujets, soutenances, rencontres, budgets, listes d'achat,
  approvisionnements, inventaire, consommables, réemploi, évaluations, comptes), chacun limité au périmètre du profil ;
  Excel, CSV ou PDF (logo et nom de l'établissement, pagination). Au-delà de 500 lignes (`SEUIL_EXPORT_FILE`),
  l'export part en file d'attente (`GenererExport`) et son auteur est notifié. Bouton « Exporter » sur les listes.
- Tableaux de bord : cartes de l'entreprise (sujets, projets suivis, livrables, évaluations à faire) ; administration :
  projets de l'année par étape, dépense réelle, réemploi, files en attente (listes, parrainages, signalements).
- Jeu de démo : grille d'évaluation, projet antérieur parrainé par Faso Tech et évalué.

**Nouvelles routes** : `sujets/{id}/cahier-des-charges`, `entreprise/projets-disponibles|projets-parraines|documents`,
`projets/{id}/parrainage`, `demandes-parrainage` (+ annulation, décision), `documents/{id}/acces-entreprise`,
`grilles-evaluation`, `projets/{id}/evaluations`, `projets/{id}/evaluation`, `rapports/types`, `exports`,
`exports/{id}/telechargement`.

**Vérifications** : API 133 tests, Pint et Larastan sans erreur ; SPA 38 tests, ESLint et build OK ; parcours vérifiés
dans le navigateur sans erreur console (entreprise : projets, export PDF ; administration : tableau de bord, grilles,
export Excel des comptes ; chef : parrainages). 232 routes API au total.

## Phase 8 : Finitions

- Jeu de démonstration couvrant chaque parcours (comptes de chaque profil, projet en cours de bout en bout,
  projet antérieur publié, parrainé et évalué, stock, budgets, liste d'achat en attente du CSAF).
- Tests de bout en bout Playwright (`spa/e2e`) : arrivée des six profils, choix d'un sujet, examen d'un compte
  rendu, circuit achat → CSAF → laboratoire → remise confirmée par l'équipe, échéance et export PDF.
- Accessibilité : audit axe (WCAG 2.1 A/AA) des écrans principaux de chaque profil, sans violation grave ni
  critique ; contraste du texte secondaire relevé (5:1).
- Performance : écrans chargés à la demande (52 fichiers JavaScript, point d'entrée de 88 ko), bibliothèques
  séparées ; Eloquent en mode strict hors production (toute requête N+1 fait échouer les tests et la recette).
- Sécurité : test automatisé de toutes les routes (session obligatoire hors liste publique, 401 pour un visiteur,
  aucune réponse réussie pour un étudiant hors de son espace) ; correction : grilles d'évaluation fermées aux
  étudiants ; `composer audit` et `npm audit` sans vulnérabilité.
- READMEs français de l'API et de la SPA, dont « Installer chez un autre établissement » ; captures mises à jour
  (thème sombre et téléphone).

**Vérifications finales** : API 136 tests (1 576 assertions), Pint et Larastan (niveau 7) sans erreur ; SPA 38 tests,
ESLint, TypeScript et build OK ; E2E 12 tests (5 parcours, 7 audits d'accessibilité) au vert sur une base fraîche ;
232 routes API.

## Ajustements après recette

- Interface : main sur tout élément cliquable ; exemples dans plus d'une centaine de champs ; bandeaux lisibles au
  survol ; chargement de page centré et état d'erreur avec « Réessayer » ; liens d'inscription côte à côte.
- Menu latéral élargi et responsive (tiroir, rail, repli conservé) ; rubrique active signalée ; un seul logo ; année
  ouverte en bas. Menu du compte : initiales, nom au survol, Mon profil, Sécurité et sessions, Préférences,
  Se déconnecter (seul endroit).
- Sécurité et sessions (sessions ouvertes, fermeture à distance, journalisée) et Préférences (thème, densité, menu,
  langue, copie des notifications par courriel, signal sonore), conservées côté serveur. Profil modifiable.
- Pages illustrées : introuvable, accès réservé, incident, session expirée, hors ligne, maintenance.
- Mes équipes : création possible dès qu'aucune équipe n'existe pour l'année ouverte (raison affichée sinon).
- Entreprise : documents partagés avec l'équipe d'un projet issu de son sujet ou parrainé ; bibliographie facultative.
- Parité v1 : filières, classes et règles gérées par le chef de son département ; projets publiés consultables par le
  département ; matériel des projets comparables ; fiche d'un composant depuis son étiquette ; suppression d'un
  compte rendu en brouillon. Les erreurs métier ne polluent plus le journal du serveur.

**Vérifications** : API 142 tests, Pint et Larastan sans erreur ; SPA 43 tests, ESLint et build OK ; E2E 12 tests
(5 parcours, 7 audits d'accessibilité dont les nouvelles pages) ; 252 routes API.

## Préparation HackEPO : promesses du dossier de candidature

### Étiquettes à QR code et lecture par la caméra

- Chaque étiquette porte un **QR code**, le **Code 128** (douchettes 1D) et l'identifiant lisible.
- Le QR code contient l'adresse de la fiche du composant (`FRONTEND_URL/etiquette/<identifiant>`) : l'appareil
  photo de n'importe quel téléphone l'ouvre directement, après connexion et contrôle des droits.
- « Lire une étiquette » accepte la **caméra** (détecteur natif du navigateur, sinon ZXing), la **saisie à la main**
  et la **douchette** (qui tape le code puis Entrée). L'adresse du QR code comme l'identifiant brut sont reconnus.
- La caméra exige HTTPS (Render) ou `localhost` ; l'en-tête `Permissions-Policy` autorise `camera=(self)`.

### Indicateurs de traçabilité et de réemploi

| Indicateur | Définition |
| --- | --- |
| Économies grâce au réemploi | Somme des **prix indicatifs** des modèles pour chaque remise d'un composant à un projet alors que ce composant avait déjà servi à un projet antérieur (affectation clôturée plus ancienne). C'est un achat que l'école n'a pas refait. Un modèle sans prix indicatif compte pour 0. |
| Taux de réemploi | Part (en %) des remises de composants qui concernent un composant ayant déjà servi. |
| Composants suivis | Composants enregistrés individuellement (étiquette), hors ceux sortis du stock ; dont disponibles. |
| Projets documentés | Projets publiés dans la base de connaissances. |
| Composants les plus empruntés | Modèles classés par nombre de remises à des projets (5 premiers). |

Visibles sur le tableau de bord de l'administration ; économies également sur ceux du CSAF et du laboratoire.

### Suggestion de projets similaires

- Pendant la rédaction d'un sujet (titre, description, mots clés), après une courte pause de frappe, EPOTracer
  affiche les **sujets proches** et les **projets déjà réalisés et publiés**, avec la raison du rapprochement
  (mots clés communs, titre proche, contenu proche). La fiche d'un sujet affiche aussi ses « Projets similaires ».
- Recherche PostgreSQL : plein texte français sans accents (`unaccent`) et similarité des titres par trigrammes
  (`pg_trgm`), avec index GIN (migration `2026_12_10_000008`). Les deux extensions sont créées par la migration
  (le propriétaire de la base y a droit, en local comme sur Neon).
- Portée : le département de l'utilisateur (tous pour l'administration). Les brouillons ne sont jamais proposés.
  Une entreprise voit les sujets ouverts aux équipes, pas les projets des départements.

### Correctif : e-mails restés en file d'attente en production

- **Cause** : dans le conteneur, la file d'attente et le planificateur tournent sous `www-data`, mais héritaient de
  `HOME=/root`. Avec une connexion PostgreSQL chiffrée (Neon), libpq tentait de lire un certificat client dans
  `/root/.postgresql/` : « Permission denied », connexion refusée, worker qui redémarre en boucle. Le site (PHP-FPM)
  et le bouton de test (envoi immédiat) marchaient, mais aucun e-mail mis en file ne partait.
- **Correctif** : `HOME=/home/www-data` pour ces deux programmes (supervisord), `PGSSLCERT`/`PGSSLKEY` vers un
  chemin inexistant mais lisible (défense en profondeur), et au démarrage une vérification de la connexion
  **sous l'utilisateur du worker** : en cas d'échec, le conteneur s'arrête avec un message clair et Render garde
  la version précédente.
- **Visibilité** : l'écran Établissement affiche la file d'envoi (en attente, en échec, dernière erreur sans secret,
  dernier passage du worker) et permet de relancer les envois en échec. Les messages de l'interface indiquent que
  l'e-mail « part dans quelques instants ».

## Projets antérieurs : archives, import et base de connaissances commune

- **Projet archivé** : fiche distincte pour les projets des années passées, menés avant EPOTracer (sans équipe ni
  comptes). Obligatoire : titre, année universitaire (2022-2023), département, filière, résumé. Facultatif : classe (libellé libre),
  type, référence, étudiants et encadrants (noms), entreprise, mots clés, objectifs, résultats, état du prototype,
  difficultés, pistes d'amélioration, matériel utilisé. Statut brouillon ou publié, corbeille avec restauration.
- **Droits** : le chef de département gère les fiches de son département, l'administration toutes. Les encadrants
  rattachés (compte lié dans la fiche, ou reconnu sans ambiguïté à l'import) peuvent compléter les ressources.
  Toute l'école lit les fiches **publiées**, tous départements confondus (le sien présélectionné) ; les entreprises
  n'y ont pas accès. Chaque action est inscrite au journal d'audit.
- **Import** (Excel, CSV, JSON, modèles téléchargeables) : aperçu ligne par ligne, erreurs explicites, doublons
  (même titre sans accents ni casse, même année, même département), puis création en brouillon. Plusieurs valeurs
  séparées par « ; », liens au format « Libellé | https://… ».
- **Ressources** : fichiers privés (stockage S3 en production) et liens, sur les archives comme sur les projets
  publiés d'EPOTracer, où l'encadrement, le chef de département et l'administration ajoutent aussi difficultés
  et pistes d'amélioration.
- **Base de connaissances commune** : projets publiés d'EPOTracer et archives publiées réunis, avec recherche et
  filtres (département, année, type, état du prototype). Les archives alimentent aussi les « Projets similaires »,
  l'indicateur « Projets documentés » et l'export « Projets antérieurs (archives) ».
- **Complétude** : pourcentage et rubriques manquantes par fiche, filtre « À compléter » dans la gestion.

## Hiérarchie Département → Filière → Classe

- **Règle** : une filière appartient à un département, une classe à une filière ; un nom de classe n'est unique que
  dans sa filière (« CI1 » peut exister en Génie Logiciel et en Intelligence Artificielle). La base l'impose par des
  clés étrangères composées : impossible d'enregistrer une classe d'une autre filière, ou une filière d'un autre
  département, pour un étudiant, une ligne de la liste officielle, une équipe ou un projet archivé.
- **Reprise des données** : chaque classe sans filière est rattachée à l'unique filière de son département, sinon à
  une filière « Filière à préciser » créée dans ce département (à renommer ou à redistribuer). Même règle pour les
  projets archivés. Filière et département des étudiants et de la liste officielle sont recalculés depuis la classe.
- **Comptes** : à l'inscription comme à la création par l'administration, département, filière puis classe sont
  proposés en cascade, facultatifs mais cohérents. L'étudiant complète ensuite son rattachement dans son profil
  (rappel sur le tableau de bord) ; une fois la classe fixée, seule l'administration le change. Sans classe,
  pas de création d'équipe. L'enseignant garde un département obligatoire (pas de filière).
- **Liste officielle** : colonne `filiere` dans les modèles (Excel, CSV, JSON) ; la classe est retrouvée par
  (filière, nom). Filières et classes absentes sont créées à la confirmation.
- **Écrans et exports** : filtres et colonnes « Filière · Classe » (liste officielle, comptes, équipes, classes),
  formulaire de classe par filière, filière obligatoire sur les projets archivés et dans leur import, exports
  « Équipes » et « Projets antérieurs » avec la filière.
