# EPOTracer — SPA (v2)

Interface web d'EPOTracer : **React 19**, **TypeScript** (strict), **Vite 8**, **Tailwind CSS 4**,
TanStack Query, React Hook Form + Zod. L'API est dans le dépôt voisin `../api`.

## Prérequis

- Node.js 24+ et npm 11+
- L'API (`../api`) lancée sur http://localhost:8000 (avec `php artisan queue:work` pour les exports volumineux)

## Installer et lancer

```bash
npm install
npm run dev       # http://localhost:5173
```

Le serveur Vite relaie `/api` et `/sanctum` vers l'API (variable `EPOTRACER_API_URL` pour changer
la cible). La SPA et l'API partagent donc la même origine : l'authentification repose sur le cookie
de session Sanctum (`HttpOnly`) et le jeton CSRF `XSRF-TOKEN`, sans jeton stocké dans le navigateur.

En production, `npm run build` produit `dist/`, à servir sur le même domaine que l'API (voir
« Installer chez un autre établissement » dans le README de l'API). Comptes de démonstration : README de l'API.

## Scripts

| Commande | Rôle |
| --- | --- |
| `npm run dev` | Serveur de développement |
| `npm run build` | Vérification TypeScript puis build de production (`dist/`, découpé par écran) |
| `npm run lint` | ESLint (règles TypeScript strictes, React, accessibilité des hooks) |
| `npm test` | Tests Vitest + Testing Library |
| `npm run e2e` | Parcours de bout en bout Playwright et audit d'accessibilité axe |
| `npm audit` | Vulnérabilités connues des dépendances |

### Tests de bout en bout

Les parcours modifient les données : lancez-les sur une base fraîchement chargée.

```bash
php artisan migrate:fresh --seed      # dans ../api, sur une base de test ou de démonstration
npx playwright install chromium       # une fois (ou E2E_CHROMIUM=/chemin/vers/chromium)
E2E_BASE_URL=http://localhost:5173 npm run e2e
```

Ils couvrent : l'arrivée de chaque profil sur son tableau de bord ; le choix d'un sujet du catalogue ;
l'examen d'un compte rendu ; le circuit complet liste d'achat → décision du CSAF → transmission →
réception au laboratoire → rapport → bon de remise → accusés de réception → confirmation ; une échéance
fixée par le chef et un export PDF de l'entreprise. `accessibilite.spec.ts` passe les écrans principaux de
chaque profil à axe (WCAG 2.1 A et AA) et échoue sur toute violation grave ou critique.

## Organisation

```
src/
  app/                    providers, routeur (écrans chargés à la demande), i18n, client TanStack Query
  components/ui/          kit d'interface : Button, Input, PasswordInput, Select, Textarea, Modal, ConfirmDialog,
                          Card, Badge, Alert, Toast, DataTable, Tabs, FileDropzone, EmptyState, StatCard…
  components/layout/      AppShell (menu par profil, fil d'Ariane), AuthLayout, ThemeToggle
  features/auth/          connexion, inscriptions (étudiant, entreprise), mot de passe, confirmation
  features/admin/         utilisateurs, liste officielle, organisation, établissement, journal, tableau de bord
  features/equipes/       équipes, invitations, chef d'équipe
  features/sujets/        fiche de sujet (éditeur, aperçu, historique), catalogue, validation, projets
  features/suivi/         espace projet, réunions et comptes rendus, soutenances, échéances, documents,
                          passation, signalements
  features/achats/        budgets, listes d'achat (équipe et CSAF), dépenses, rapports d'approvisionnement
  features/laboratoire/   stock, catalogue, inventaires, défauts, approvisionnements, remises, matériel
  features/entreprises/   parrainages, projets suivis, livrables partagés, évaluations, grilles
  features/rapports/      rapports et exports (Excel, PDF, CSV), bouton « Exporter » des listes
  features/notifications/ cloche et page des notifications
  features/dashboard/     tableau de bord par profil
  lib/                    client HTTP (cookies, CSRF, 401, 419, téléchargements), formats (dates, FCFA)
  locales/                traductions communes (fr) ; chaque fonctionnalité peut avoir les siennes
e2e/                      parcours Playwright et audit d'accessibilité
docs/captures/            captures d'écran de chaque phase (clair, sombre, mobile)
```

## Menus par acteur

Étudiant, enseignant, chef de département, administrateur, CSAF, responsable de laboratoire et entreprise
ont chacun leur menu ; toutes les rubriques sont livrées. Les pages interdites à un profil le redirigent.

## Principes d'interface

- Design hérité de la v1 (police Manrope, vert forêt, cartes, badges) en thème clair et sombre.
- Aucun identifiant technique (UUID) affiché ; titres de fenêtre uniquement dans les modales.
- Toute action destructive ou sensible passe par une confirmation ; chaque action répond par un message.
- Accessibilité : libellés reliés aux champs, erreurs annoncées, navigation au clavier (onglets, modales),
  contraste d'au moins 4,5:1 pour le texte, audit axe automatisé.
- Montants en francs CFA, dates au format français.
