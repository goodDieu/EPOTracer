import { expect, test } from '@playwright/test'
import { MOT_DE_PASSE, session, toast } from './outils'

const ADMIN = 'admin@epotracer.local'

/** Hiérarchie Département → Filière → Classe : inscription, profil et organisation. */

test("l'inscription propose département, filière puis classe, sans les rendre obligatoires", async ({ page }) => {
  const n = String(Date.now()).slice(-7)
  await page.goto('/inscription')
  await expect(page.getByLabel('Filière (facultatif)')).toBeDisabled()
  await expect(page.getByLabel('Classe (facultatif)')).toBeDisabled()

  await page.getByLabel('Département (facultatif)').selectOption({ label: 'Génie Informatique' })
  await expect(page.getByLabel('Filière (facultatif)').getByRole('option', { name: 'Intelligence Artificielle' })).toBeAttached()
  await page.getByLabel('Filière (facultatif)').selectOption({ label: 'Génie Logiciel' })
  // Seules les classes de la filière choisie sont proposées.
  await expect(page.getByLabel('Classe (facultatif)').getByRole('option', { name: 'CI2 GI' })).toBeAttached()
  await expect(page.getByLabel('Classe (facultatif)').getByRole('option', { name: 'CI3 IA' })).toHaveCount(0)
  await page.getByLabel('Classe (facultatif)').selectOption({ label: 'CI2 GI' })

  // Changer de département vide la filière et la classe.
  await page.getByLabel('Département (facultatif)').selectOption({ label: 'Génie Électrique' })
  await expect(page.getByLabel('Filière (facultatif)')).toHaveValue('')
  await expect(page.getByLabel('Classe (facultatif)')).toBeDisabled()
  await page.getByLabel('Filière (facultatif)').selectOption({ label: 'Énergies renouvelables' })
  await page.getByLabel('Classe (facultatif)').selectOption({ label: 'CI1 GE' })

  await page.locator('#ine').fill(`N9${n}2026`)
  await page.locator('#prenom').fill('Inès')
  await page.locator('#nom').fill('Sanou')
  await page.locator('#email').fill(`ines.sanou.${n}@exemple.bf`)
  await page.locator('#password').fill(MOT_DE_PASSE)
  await page.locator('#password_confirmation').fill(MOT_DE_PASSE)
  await page.getByRole('button', { name: 'Créer mon compte' }).click()
  await expect(page.getByRole('status').filter({ hasText: /ines\.sanou/ })).toBeVisible()
})

test("un étudiant sans classe complète son rattachement dans son profil, puis il est figé", async ({ browser }) => {
  const n = String(Date.now()).slice(-7)
  const email = `paul.zongo.${n}@exemple.bf`
  const provisoire = `Provisoire-${n}!a`

  // L'administration crée le compte sans rattachement.
  const admin = await session(browser, ADMIN)
  await admin.goto('/utilisateurs')
  await admin.getByRole('button', { name: 'Créer un compte' }).click()
  const fenetre = admin.getByRole('dialog', { name: 'Créer un compte' })
  await fenetre.getByLabel('Profil').selectOption('ETUDIANT')
  await fenetre.getByLabel('Prénom').fill('Paul')
  await fenetre.getByLabel('Nom', { exact: true }).fill('Zongo')
  await fenetre.getByLabel('Adresse e-mail').fill(email)
  await fenetre.getByLabel('INE').fill(`N8${n}2026`)
  await fenetre.getByLabel('Mot de passe provisoire (facultatif)').fill(provisoire)
  await fenetre.getByRole('button', { name: 'Créer et inviter' }).click()
  await toast(admin, /invitation/i)

  // Première connexion : nouveau mot de passe, puis rappel sur le tableau de bord.
  const contexte = await browser.newContext()
  const etudiant = await contexte.newPage()
  await etudiant.goto('/connexion')
  await etudiant.locator('#email').fill(email)
  await etudiant.locator('#password').fill(provisoire)
  await etudiant.getByRole('button', { name: /Se connecter/ }).click()
  await etudiant.locator('#current_password').fill(provisoire)
  await etudiant.locator('#password').fill(MOT_DE_PASSE)
  await etudiant.locator('#password_confirmation').fill(MOT_DE_PASSE)
  await etudiant.getByRole('button', { name: 'Changer le mot de passe' }).click()
  await expect(etudiant.getByRole('heading', { level: 1, name: /Bonjour/ })).toBeVisible()

  await etudiant.getByRole('link', { name: /Complétez votre rattachement/ }).click()
  await expect(etudiant.getByRole('heading', { name: 'Mon rattachement' })).toBeVisible()
  await etudiant.getByLabel('Département', { exact: true }).selectOption({ label: 'Génie Informatique' })
  await etudiant.getByLabel('Filière', { exact: true }).selectOption({ label: 'Intelligence Artificielle' })
  await etudiant.getByLabel('Classe', { exact: true }).selectOption({ label: 'CI3 IA' })
  await etudiant.getByRole('button', { name: 'Enregistrer mon rattachement' }).click()
  await toast(etudiant, /créer ou rejoindre une équipe/)
  await expect(etudiant.getByText('Fixé : pour le changer, adressez-vous à la scolarité.')).toBeVisible()
  await expect(etudiant.getByText('CI3 IA')).toBeVisible()

  await etudiant.goto('/')
  await expect(etudiant.getByRole('link', { name: /Complétez votre rattachement/ })).toHaveCount(0)
  await contexte.close()
})

test("un même nom de classe est permis dans deux filières, pas deux fois dans la même", async ({ browser }) => {
  const nom = `Classe test ${String(Date.now()).slice(-6)}`
  const admin = await session(browser, ADMIN)
  await admin.goto('/organisation')
  await admin.getByRole('tab', { name: 'Classes' }).click()

  const ajouter = async (filiere: string) => {
    await admin.getByRole('button', { name: 'Ajouter une classe' }).click()
    const fenetre = admin.getByRole('dialog', { name: 'Ajouter une classe' })
    await fenetre.getByLabel('Filière').selectOption({ label: filiere })
    await fenetre.getByLabel('Nom').fill(nom)
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click()
    return fenetre
  }

  await ajouter('Génie Informatique · Génie Logiciel')
  await toast(admin, 'Une classe a été ajouté(e).')
  await ajouter('Génie Informatique · Intelligence Artificielle')
  await toast(admin, 'Une classe a été ajouté(e).')
  const fenetre = await ajouter('Génie Informatique · Génie Logiciel')
  await expect(fenetre.getByText('Cette filière a déjà une classe de ce nom.')).toBeVisible()
})
