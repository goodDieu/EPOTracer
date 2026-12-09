# EPOTracer — SPA (v2)

Interface web d'EPOTracer : **React 19**, **TypeScript** (strict), **Vite 8**, **Tailwind CSS 4**.

## Prérequis

- Node.js 24+ et npm 11+
- L'API (`../api`) lancée sur http://localhost:8000

## Installer et lancer

```bash
npm install
npm run dev       # http://localhost:5173
```

Le serveur Vite relaie `/api` et `/sanctum` vers l'API (variable `EPOTRACER_API_URL` pour changer
la cible). La SPA et l'API partagent donc la même origine : l'authentification repose sur le cookie
de session Sanctum (`HttpOnly`) et le jeton CSRF `XSRF-TOKEN`, sans jeton stocké dans le navigateur.

Comptes de démonstration : voir le README de l'API.

## Scripts

| Commande | Rôle |
| --- | --- |
| `npm run dev` | Serveur de développement |
| `npm run build` | Vérification TypeScript puis build de production (`dist/`) |
| `npm run lint` | ESLint (configuration « flat », règles TypeScript strictes) |
| `npm test` | Tests Vitest + Testing Library |

## Organisation

```
src/
  app/                  providers, routeur, i18n, client TanStack Query
  components/ui/        kit d'interface : Button, Input, PasswordInput, Select, Modal, Card,
                        Badge, Alert, Toast, EmptyState, Spinner
  components/layout/    AppShell (menu par profil), AuthLayout, ThemeToggle
  features/auth/        connexion, inscriptions (étudiant, entreprise), mot de passe, confirmation
  features/admin/       utilisateurs, liste officielle (import), organisation, établissement, journal
  features/entreprises/ demandes de compte entreprise (chef de département, administration)
  features/notifications/ cloche de la barre supérieure et page des notifications
  features/profil/      profil, changement de mot de passe, mot de passe par défaut (admin)
  features/dashboard/   tableau de bord par profil
  lib/                  client HTTP (cookies, CSRF, 401, 419), thème
  locales/              traductions communes (fr) ; chaque fonctionnalité a ses propres fichiers
```

## Menus par acteur

Chaque acteur a son propre menu (étudiant, enseignant, chef de département, administrateur, CSAF,
responsable de laboratoire, entreprise). Les rubriques des phases suivantes y figurent déjà avec la
mention « bientôt » et indiquent leur phase de livraison.

## Principes d'interface

- Tous les champs mot de passe ont un bouton accessible « Afficher / Masquer ».
- Aucun identifiant technique (UUID) n'est affiché : on montre le nom complet.
- Les titres n'apparaissent que dans les modales, jamais de libellés techniques (méthode HTTP…).
- Thème clair / sombre, navigation au clavier, contrastes suffisants.
