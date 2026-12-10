import { execFileSync } from 'node:child_process'
import { mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { chromium, expect, test, type Page } from '@playwright/test'
import { MOT_DE_PASSE, session } from './outils'

const LABO = 'labo@epotracer.local'

/** Premier composant du stock du laboratoire (identifiant imprimé et id). */
async function premierComposant(page: Page): Promise<{ id: string; identifiant: string }> {
  const reponse = await page.request.get('/api/v1/stock/composants?page=1', { headers: { Accept: 'application/json', Referer: new URL(page.url()).origin + '/' } })
  expect(reponse.ok()).toBeTruthy()
  const corps = (await reponse.json()) as { data: { id: string; identifiant: string }[] }
  const premier = corps.data.at(0)
  if (!premier) throw new Error('Aucun composant dans le jeu de démo')
  return premier
}

function ficheOuverte(page: Page, identifiant: string) {
  return expect(page.getByRole('dialog', { name: new RegExp(identifiant) })).toBeVisible()
}

test('étiquette lue à la douchette ou ouverte par le lien du QR code', async ({ browser }) => {
  const page = await session(browser, LABO)
  const { identifiant } = await premierComposant(page)

  // Douchette : elle « tape » le code dans le champ puis Entrée.
  await page.goto('/inventaire')
  await page.getByLabel('Lire une étiquette').fill(identifiant)
  await page.getByLabel('Lire une étiquette').press('Enter')
  await ficheOuverte(page, identifiant)
  await expect(page.getByText('Historique des affectations')).toBeVisible()
  await page.keyboard.press('Escape')

  // Le QR code contient l'adresse /etiquette/<identifiant> : la fiche s'ouvre directement.
  await page.goto(`/etiquette/${encodeURIComponent(identifiant)}`)
  await expect(page).toHaveURL(/\/inventaire$/)
  await ficheOuverte(page, identifiant)
})

test('scan par la caméra d’une étiquette imprimée par EPOTracer', async ({ browser }) => {
  const outils = ['pdftoppm', 'ffmpeg'].every((o) => {
    try {
      execFileSync('which', [o])
      return true
    } catch {
      return false
    }
  })
  test.skip(!outils, 'pdftoppm et ffmpeg sont nécessaires pour simuler la caméra')

  // 1. Imprimer la planche d'étiquettes du premier composant (PDF de l'application).
  const page = await session(browser, LABO)
  const { id, identifiant } = await premierComposant(page)
  const jeton = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? ''
  const pdf = await page.request.post('/api/v1/stock/etiquettes', {
    data: { ids: [id] },
    headers: { Accept: 'application/pdf', 'X-XSRF-TOKEN': decodeURIComponent(jeton), Referer: new URL(page.url()).origin + '/' },
  })
  expect(pdf.ok()).toBeTruthy()

  // 2. En faire la vidéo d'une caméra (le haut de la page, là où se trouve l'étiquette).
  const dossier = mkdtempSync(join(tmpdir(), 'epo-camera-'))
  writeFileSync(join(dossier, 'etiquettes.pdf'), await pdf.body())
  execFileSync('pdftoppm', ['-r', '110', '-png', '-f', '1', '-l', '1', '-singlefile', join(dossier, 'etiquettes.pdf'), join(dossier, 'page')])
  const video = join(dossier, 'camera.y4m')
  execFileSync('ffmpeg', ['-loglevel', 'error', '-y', '-loop', '1', '-i', join(dossier, 'page.png'), '-vf', 'crop=iw/2:ih/6:0:0,scale=640:-2,pad=640:480:0:(oh-ih)/2:white,format=yuv420p', '-t', '4', '-r', '10', video])

  // 3. Navigateur dont la caméra « filme » cette étiquette.
  const navigateur = await chromium.launch({
    ...(process.env.E2E_CHROMIUM ? { executablePath: process.env.E2E_CHROMIUM } : {}),
    args: ['--no-sandbox', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', `--use-file-for-fake-video-capture=${video}`],
  })
  const contexte = await navigateur.newContext({ baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:5173', locale: 'fr-FR', permissions: ['camera'] })
  const scanne = await contexte.newPage()
  await scanne.goto('/connexion')
  await scanne.locator('#email').fill(LABO)
  await scanne.locator('#password').fill(MOT_DE_PASSE)
  await scanne.getByRole('button', { name: /Se connecter/ }).click()
  await expect(scanne.getByRole('heading', { level: 1, name: /Bonjour/ })).toBeVisible()

  await scanne.goto('/inventaire')
  const debut = Date.now()
  await scanne.getByRole('button', { name: 'Scanner' }).click()
  await ficheOuverte(scanne, identifiant)
  // Indicateur du dossier : historique retrouvé en quelques secondes à partir du QR code.
  expect(Date.now() - debut).toBeLessThan(8000)
  await expect(scanne.getByText('Historique des affectations')).toBeVisible()
  await navigateur.close()
})

test('suggestion de projets similaires pendant la rédaction d’un sujet', async ({ browser }) => {
  const page = await session(browser, 'enseignant@epotracer.local')
  await page.goto('/sujets/nouveau')
  await expect(page.getByText(/Saisissez le titre ou les mots clés/)).toBeVisible()
  await page.getByLabel('Titre du projet').fill('Station meteo connectee')
  const panneau = page.getByRole('heading', { name: 'Projets similaires' }).locator('xpath=ancestor::*[contains(@class,"rounded")][1]')
  await expect(panneau.getByRole('link').first()).toBeVisible()
})
