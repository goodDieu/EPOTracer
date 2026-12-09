# EPOTracer v2 — Avancement

Chaque phase se termine par les vérifications complètes (tests, Pint, Larastan niveau 7, ESLint, Vitest, build)
et des commits locaux. Les vérifications tournent sur une base PostgreSQL temporaire, jamais sur la base de développement.

## Phases 1 à 3 (rappel)

- **Phase 1 — Socle** : Laravel 13 + PostgreSQL 18, Sanctum en mode SPA, sécurité (en-têtes, limitation de débit,
  verrouillage), journal d'audit en ajout seul ; SPA React 19 + Vite 8 + Tailwind 4.
- **Phase 2 — Administration** : organisation de l'établissement, liste officielle (import JSON/CSV/Excel avec aperçu),
  comptes et mot de passe par défaut, inscriptions, notifications, journal lisible et exportable.
- **Phase 3 — Équipes** : équipes en cartes, invitations, chef d'équipe, taille maximale par département,
  tableau de bord étudiant ; refonte visuelle reprenant l'identité de la v1.

## Phase 4 — Sujets (9 décembre 2026)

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
