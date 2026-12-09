import { expect, test } from '@playwright/test'
import { session, toast } from './outils'

test.describe.configure({ mode: 'serial' })

test('chaque profil arrive sur son tableau de bord', async ({ browser }) => {
  for (const [email, badge] of [
    ['admin@epotracer.local', 'Administrateur'],
    ['etudiant@epotracer.local', 'Étudiant'],
    ['enseignant@epotracer.local', 'Chef du département'],
    ['csaf@epotracer.local', 'CSAF'],
    ['labo@epotracer.local', 'Responsable de laboratoire'],
    ['entreprise@epotracer.local', 'Entreprise'],
  ] as const) {
    const page = await session(browser, email)
    await expect(page.locator('main').getByText(new RegExp(badge)).first()).toBeVisible()
    await page.context().close()
  }
})

test("l'équipe choisit un sujet du catalogue", async ({ browser }) => {
  const page = await session(browser, 'etudiant@epotracer.local')
  await page.getByRole('link', { name: 'Sujets du département' }).click()
  await page.getByText('Plateforme de covoiturage pour les étudiants').click()
  await page.getByRole('button', { name: 'Choisir ce sujet pour mon équipe' }).click()
  await page.locator('dialog[open]').getByRole('button', { name: /^Choisir$/ }).click()
  await expect(page.getByText(/Sujet attribué/).first()).toBeVisible()
  await page.context().close()
})

test("l'encadrante approuve le compte rendu soumis", async ({ browser }) => {
  const page = await session(browser, 'awa.traore@epo.bf')
  await page.goto('/reunions?periode=passees')
  await page.getByRole('button', { name: 'Examiner le compte rendu' }).click()
  await page.locator('dialog[open]').getByRole('button', { name: 'Approuver' }).click()
  await toast(page, 'Compte rendu approuvé.')
  await expect(page.getByText('Approuvé').first()).toBeVisible()
  await page.context().close()
})

test('achat, approvisionnement et remise du matériel de bout en bout', async ({ browser }) => {
  // CSAF : validation puis transmission au laboratoire.
  const csaf = await session(browser, 'csaf@epotracer.local')
  await csaf.goto('/listes-achat')
  await csaf.getByRole('button', { name: /Solaire Connect/ }).click()
  await csaf.locator('dialog[open]').getByRole('button', { name: /^Valider/ }).click()
  await toast(csaf, 'Liste validée.')
  await csaf.goto('/listes-achat?filtre=a_transmettre')
  await csaf.getByRole('button', { name: /Solaire Connect/ }).click()
  await csaf.locator('dialog[open]').getByRole('button', { name: 'Transmettre au laboratoire' }).click()
  await toast(csaf, 'Liste transmise au laboratoire.')
  await csaf.context().close()

  // Laboratoire : réception de chaque article, rapport, bon de remise vérifié.
  const labo = await session(browser, 'labo@epotracer.local')
  await labo.goto('/approvisionnements')
  await expect(labo.getByRole('button', { name: 'Mettre à jour' }).first()).toBeVisible()
  const boutons = labo.getByRole('button', { name: 'Mettre à jour' })
  for (let restantes = await boutons.count(); restantes > 0; restantes--) {
    await boutons.first().click()
    const modale = labo.locator('dialog[open]')
    await modale.locator('#appro-statut').selectOption('RECUE')
    if (await modale.locator('#appro-modele').count()) await modale.locator('#appro-modele').selectOption({ index: 1 })
    await modale.locator('#appro-emplacement').selectOption({ index: 1 })
    await modale.getByRole('button', { name: 'Enregistrer' }).click()
    await toast(labo, /Réception enregistrée/)
    await expect(modale).toHaveCount(0)
    await expect(boutons).toHaveCount(restantes - 1)
  }
  await labo.getByRole('button', { name: 'Remettre le rapport' }).click()
  await toast(labo, /Rapport remis/)
  await labo.goto('/remises')
  await labo.getByRole('button', { name: 'Préparer le bon' }).first().click()
  const bon = labo.locator('dialog[open]')
  await expect(bon.getByText('En préparation')).toBeVisible()
  for (;;) {
    const remis = bon.getByRole('button', { name: 'Remis', exact: true }).first()
    if ((await remis.count()) === 0) break
    const restantes = await bon.getByRole('button', { name: 'Remis', exact: true }).count()
    await remis.click()
    await expect(bon.getByRole('button', { name: 'Remis', exact: true })).toHaveCount(restantes - 1)
  }
  await labo.context().close()

  // Équipe : chaque membre accuse réception, le chef d'équipe confirme.
  for (const email of ['ousmane.compaore@etu.epo.bf', 'aicha.sawadogo@etu.epo.bf']) {
    const etudiant = await session(browser, email)
    await etudiant.goto('/materiel')
    await etudiant.getByRole('button', { name: 'Accuser réception' }).click()
    await etudiant.locator('dialog[open]').getByRole('button', { name: /Je confirme avoir reçu/ }).click()
    await toast(etudiant, 'Réception enregistrée.')
    if (email.startsWith('aicha')) {
      await etudiant.getByRole('button', { name: 'Confirmer la remise' }).click()
      await toast(etudiant, /Remise confirmée/)
      await etudiant.goto('/')
      await expect(etudiant.getByText(/En réalisation/).first()).toBeVisible()
    }
    await etudiant.context().close()
  }
})

test("le chef fixe une échéance et l'entreprise exporte ses projets en PDF", async ({ browser }) => {
  const chef = await session(browser, 'enseignant@epotracer.local')
  await chef.goto('/echeances')
  await chef.locator('#echeance-nature').selectOption('SOUMISSION_IDEE')
  await chef.locator('#echeance-date').fill('2027-03-15')
  await chef.getByRole('button', { name: 'Enregistrer' }).click()
  await toast(chef, 'Échéance enregistrée.')
  await expect(chef.getByRole('cell', { name: 'Soumission des idées' }).first()).toBeVisible()
  await chef.context().close()

  const entreprise = await session(browser, 'entreprise@epotracer.local')
  await entreprise.goto('/projets-suivis')
  await expect(entreprise.getByText('Station météo connectée à faible coût')).toBeVisible()
  await entreprise.getByRole('button', { name: 'Exporter' }).click()
  const [telechargement] = await Promise.all([entreprise.waitForEvent('download'), entreprise.getByRole('menuitem', { name: 'PDF' }).click()])
  expect(telechargement.suggestedFilename()).toMatch(/^projets-.*\.pdf$/)
  await entreprise.context().close()
})
