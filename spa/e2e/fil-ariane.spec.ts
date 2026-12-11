import { expect, test } from '@playwright/test'
import { session } from './outils'

test("fil d'Ariane sur ordinateur : Accueil, page parente, nom réel de la page", async ({ browser }) => {
  const page = await session(browser, 'enseignant@epotracer.local')
  // Pas de fil sur le tableau de bord.
  await expect(page.getByRole('navigation', { name: "Fil d'Ariane" })).toHaveCount(0)

  await page.goto('/projets-anterieurs')
  const lien = page.getByRole('main').getByRole('link').filter({ hasText: /Station météorologique solaire/ }).first()
  const titre = (await lien.innerText()).trim()
  await lien.click()
  const fil = page.getByRole('navigation', { name: "Fil d'Ariane" })
  await expect(fil.getByRole('link', { name: 'Accueil' })).toBeVisible()
  await expect(fil.getByRole('link', { name: 'Projets antérieurs' })).toBeVisible()
  const courant = fil.locator('[aria-current="page"]')
  await expect(courant).toHaveText(titre)
  await expect(courant).toHaveAttribute('title', titre)

  // Remonter d'un niveau, puis à l'accueil.
  await fil.getByRole('link', { name: 'Projets antérieurs' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Projets antérieurs' })).toBeVisible()
  await page.getByRole('navigation', { name: "Fil d'Ariane" }).getByRole('link', { name: 'Accueil' }).click()
  await expect(page.getByRole('heading', { level: 1, name: /Bonjour/ })).toBeVisible()
})

test("fil d'Ariane sur mobile : un lien de retour vers la page parente", async ({ browser }) => {
  const page = await session(browser, 'enseignant@epotracer.local')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/projets-anterieurs/archives/nouveau')
  const fil = page.getByRole('navigation', { name: "Fil d'Ariane" })
  // La liste complète est masquée, seul le retour vers « Gérer les projets antérieurs » est visible.
  await expect(fil.locator('ol')).toBeHidden()
  await fil.getByRole('link', { name: 'Gérer les projets antérieurs' }).click()
  await expect(page).toHaveURL(/\/projets-anterieurs\/gestion$/)
  await page.getByRole('navigation', { name: "Fil d'Ariane" }).getByRole('link', { name: 'Projets antérieurs' }).click()
  await expect(page).toHaveURL(/\/projets-anterieurs$/)
})
