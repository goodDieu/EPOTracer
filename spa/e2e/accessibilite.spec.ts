import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'
import { session } from './outils'

/** Aucune violation grave ou critique (WCAG 2.1 A et AA) sur les écrans principaux de chaque profil. */
const ECRANS: [string, string[]][] = [
  ['etudiant@epotracer.local', ['/', '/equipes', '/sujets', '/reunions', '/materiel', '/listes-achat', '/exports', '/securite', '/preferences', '/profil', '/projets-anterieurs', '/introuvable']],
  ['enseignant@epotracer.local', ['/', '/mes-sujets', '/validation-sujets', '/soutenances', '/echeances', '/depenses-departement', '/parrainages', '/departement', '/projets-anterieurs', '/projets-anterieurs/gestion', '/projets-anterieurs/archives/nouveau']],
  ['csaf@epotracer.local', ['/', '/listes-achat', '/budgets', '/rapports-approvisionnement']],
  ['labo@epotracer.local', ['/', '/inventaire', '/inventaire?onglet=catalogue', '/approvisionnements', '/remises']],
  ['entreprise@epotracer.local', ['/', '/propositions', '/projets-disponibles', '/projets-suivis']],
  ['admin@epotracer.local', ['/', '/utilisateurs', '/organisation', '/journal-audit', '/grilles-evaluation']],
]

test('connexion accessible', async ({ page }) => {
  await page.goto('/connexion')
  const resultat = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa']).analyze()
  expect(resultat.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical')).toEqual([])
})

for (const [email, chemins] of ECRANS) {
  test(`écrans accessibles (${email})`, async ({ browser }) => {
    const page = await session(browser, email)
    const toutes: string[] = []
    for (const chemin of chemins) {
      await page.goto(chemin)
      await page.waitForLoadState('networkidle')
      const resultat = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa']).analyze()
      const graves = resultat.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${chemin} : ${v.id} (${v.nodes.length}) ${v.nodes[0]?.target.join(' ') ?? ''}`)
      toutes.push(...graves)
    }
    expect(toutes, toutes.join('\n')).toEqual([])
    await page.context().close()
  })
}
