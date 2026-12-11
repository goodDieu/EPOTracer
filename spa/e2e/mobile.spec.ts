import { expect, test, type Page } from '@playwright/test'
import { session } from './outils'

/**
 * Aucune page ne déborde horizontalement sur téléphone (360 et 390 px) ni sur tablette (768 px) :
 * ni la page entière, ni un élément qui sortirait de l'écran (hors cadres défilants prévus, comme les tableaux).
 */
const LARGEURS = [
  { width: 360, height: 740 },
  { width: 390, height: 844 },
  { width: 768, height: 1024 },
]

const PUBLIQUES = ['/connexion', '/inscription', '/inscription-entreprise', '/mot-de-passe-oublie']

const ROUTES: [string, string[]][] = [
  [
    'admin@epotracer.local',
    ['/', '/utilisateurs', '/liste-officielle', '/organisation', '/etablissement', '/journal-audit', '/demandes-entreprises', '/exports', '/securite', '/preferences', '/profil', '/notifications'],
  ],
  [
    'admin@epotracer.local',
    ['/projets-anterieurs', '/projets-anterieurs/gestion', '/projets-anterieurs/archives/nouveau', '/equipes-departement', '/sujets', '/budgets', '/inventaire', '/materiel', '/grilles-evaluation', '/soutenances'],
  ],
  [
    'etudiant@epotracer.local',
    ['/', '/equipes', '/sujets', '/sujets/nouveau', '/idees', '/mes-sujets', '/reunions', '/rapports', '/echeances'],
  ],
  ['etudiant@epotracer.local', ['/listes-achat', '/materiel', '/materiel-emprunte', '/signalements', '/projets-anterieurs', '/exports', '/profil', '/notifications', '/preferences', '/securite']],
  [
    'enseignant@epotracer.local',
    ['/', '/sujets/nouveau', '/mes-sujets', '/sujets-departement', '/equipes-encadrees', '/validation-sujets', '/propositions', '/equipes-departement', '/departement', '/reunions', '/soutenances', '/rapports', '/echeances', '/grilles-evaluation', '/depenses-departement', '/projets-anterieurs/gestion'],
  ],
  ['csaf@epotracer.local', ['/', '/budgets', '/listes-achat', '/approvisionnements', '/rapports-approvisionnement', '/depenses-departement', '/exports']],
  ['labo@epotracer.local', ['/', '/inventaire', '/inventaire?onglet=catalogue', '/materiel', '/remises', '/approvisionnements', '/listes-achat', '/signalements']],
  ['entreprise@epotracer.local', ['/', '/projets-disponibles', '/projets-suivis', '/documents-partages', '/parrainages', '/sujets/nouveau', '/propositions']],
]

/** Pages à paramètre : on suit le premier lien de chaque sorte trouvé sur les pages visitées. */
const DYNAMIQUES = [/^\/sujets\/[0-9a-f-]{36}$/, /^\/projets\/[0-9a-f-]{36}$/, /^\/projets-anterieurs\/archives\/[0-9a-f-]{36}$/]

async function debordements(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const largeur = document.documentElement.clientWidth
    const fautes: string[] = []
    if (document.documentElement.scrollWidth > largeur) fautes.push(`page ${String(document.documentElement.scrollWidth)}px > ${String(largeur)}px`)
    const cadre = (el: Element) => {
      for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) if (/(auto|scroll|hidden|clip)/.test(getComputedStyle(p).overflowX)) return true
      return false
    }
    for (const el of document.querySelectorAll('body *')) {
      const r = el.getBoundingClientRect()
      if (r.width === 0 || r.right <= largeur + 1 || getComputedStyle(el).position === 'fixed' || cadre(el)) continue
      const parent = el.parentElement
      if (parent && parent.getBoundingClientRect().right > largeur + 1 && !cadre(parent)) continue
      fautes.push(`${el.tagName.toLowerCase()}.${(el.getAttribute('class') ?? '').split(' ').slice(0, 3).join('.')} (${String(Math.round(r.right))}px) « ${el.textContent.trim().slice(0, 40)} »`)
    }
    return fautes.slice(0, 5)
  })
}

async function verifier(page: Page, chemins: string[]): Promise<string[]> {
  const fautes: string[] = []
  for (const taille of LARGEURS) {
    await page.setViewportSize(taille)
    for (const chemin of chemins) {
      await page.goto(chemin)
      await page.waitForLoadState('networkidle')
      for (const f of await debordements(page)) fautes.push(`${chemin} @${String(taille.width)} : ${f}`)
    }
  }
  return fautes
}

test('pages publiques sans débordement sur mobile et tablette', async ({ page }) => {
  expect(await verifier(page, PUBLIQUES)).toEqual([])
})

for (const [i, [email, chemins]] of ROUTES.entries()) {
  test(`aucun débordement horizontal (${email}, lot ${String(i + 1)})`, async ({ browser }) => {
    // Chaque page est vue à trois largeurs : plus long qu'un parcours ordinaire.
    test.setTimeout(240_000)
    const page = await session(browser, email)
    const dynamiques = new Set<string>()
    for (const chemin of chemins) {
      await page.goto(chemin)
      await page.waitForLoadState('networkidle')
      const liens = await page.$$eval('a[href]', (as) => as.map((a) => new URL((a as HTMLAnchorElement).href).pathname))
      for (const motif of DYNAMIQUES) {
        const lien = liens.find((l) => motif.test(l))
        if (lien && ![...dynamiques].some((d) => motif.test(d))) dynamiques.add(lien)
      }
    }
    const aVerifier = [...chemins, ...dynamiques]
    for (const d of dynamiques) if (d.startsWith('/sujets/') && email !== 'admin@epotracer.local') aVerifier.push(`${d}/modifier`)
    expect(await verifier(page, aVerifier)).toEqual([])
  })
}
