import { expect, type Browser, type Page } from '@playwright/test'

export const MOT_DE_PASSE = process.env.DEMO_PASSWORD ?? 'Demo-EPOTracer-2026!'

/** Ouvre une session dans un contexte isolé ; échoue si une erreur JavaScript survient sur la page. */
export async function session(browser: Browser, email: string): Promise<Page> {
  const contexte = await browser.newContext()
  const page = await contexte.newPage()
  page.on('pageerror', (e) => {
    throw e
  })
  await page.goto('/connexion')
  await page.locator('#email').fill(email)
  await page.locator('#password').fill(MOT_DE_PASSE)
  await page.getByRole('button', { name: /Se connecter/ }).click()
  await expect(page.getByRole('heading', { level: 1, name: /Bonjour/ })).toBeVisible()
  return page
}

export async function toast(page: Page, texte: RegExp | string) {
  await expect(page.getByRole('status').filter({ hasText: texte }).first()).toBeVisible()
}
