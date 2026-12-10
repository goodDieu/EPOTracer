import { defineConfig, devices } from '@playwright/test'

/**
 * Parcours de bout en bout sur une pile EPOTracer démarrée avec le jeu de démo fraîchement chargé
 * (`php artisan migrate:fresh --seed`). Adresse de la SPA : E2E_BASE_URL (http://localhost:5173 par défaut).
 * Navigateur : E2E_CHROMIUM (chemin d'un Chromium installé) ou celui de `npx playwright install chromium`.
 */
export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 90_000,
  expect: { timeout: 10_000 },
  reporter: [['list']],
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:5173',
    locale: 'fr-FR',
    trace: 'off',
    ...devices['Desktop Chrome'],
    launchOptions: process.env.E2E_CHROMIUM ? { executablePath: process.env.E2E_CHROMIUM, args: ['--no-sandbox'] } : {},
  },
})
