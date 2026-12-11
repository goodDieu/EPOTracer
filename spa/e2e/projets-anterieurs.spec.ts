import { expect, test } from '@playwright/test'
import { session, toast } from './outils'

const CHEF = 'enseignant@epotracer.local'
const ETUDIANT = 'etudiant@epotracer.local'

test('le chef ajoute un projet antérieur, le publie, et un étudiant le consulte', async ({ browser }) => {
  const titre = `Banc solaire connecté ${String(Date.now()).slice(-5)}`
  const chef = await session(browser, CHEF)
  await chef.goto('/projets-anterieurs/archives/nouveau')
  await chef.getByLabel('Titre du projet').fill(titre)
  await chef.getByLabel('Année universitaire').fill('2021-2022')
  await chef.getByLabel('Filière').selectOption({ label: 'Génie Logiciel' })
  await chef.getByLabel('Résumé').fill('Banc de mesure du rendement de panneaux solaires, avec suivi à distance.')
  await chef.getByRole('button', { name: 'Ajouter en brouillon' }).click()
  await toast(chef, /ajouté en brouillon/)
  await expect(chef.getByRole('heading', { level: 1, name: titre })).toBeVisible()
  await expect(chef.getByText('Brouillon', { exact: true })).toBeVisible()

  // Brouillon : invisible pour un étudiant.
  const etudiant = await session(browser, ETUDIANT)
  await etudiant.goto('/projets-anterieurs?departement=tous')
  await expect(etudiant.getByRole('heading', { level: 1, name: 'Projets antérieurs' })).toBeVisible()
  await expect(etudiant.getByRole('link', { name: titre })).toHaveCount(0)

  await chef.getByRole('button', { name: 'Publier' }).click()
  await toast(chef, /visible de toute/)

  await etudiant.reload()
  await etudiant.getByRole('link', { name: titre }).click()
  await expect(etudiant.getByRole('heading', { level: 1, name: titre })).toBeVisible()
  await expect(etudiant.getByRole('button', { name: 'Publier' })).toHaveCount(0)
})

test('le chef importe des projets antérieurs : aperçu, erreurs, puis brouillons', async ({ browser }) => {
  const suffixe = String(Date.now()).slice(-5)
  const csv = [
    'annee;departement;filiere;type;titre;resume;mots_cles;etudiants',
    `2020-2021;GI;Génie Logiciel;PFA;Pointeuse RFID ${suffixe};Contrôle d'accès par badge RFID.;"RFID; Arduino";Awa O.; Issa Z.`,
    `2020-2021;GI;Génie Logiciel;PFA;;Ligne sans titre.;;`,
    `2020-2021;GI;Réseaux;PFA;Filière absente ${suffixe};Filière inconnue du département.;;`,
  ].join('\n')
  const chef = await session(browser, CHEF)
  await chef.goto('/projets-anterieurs/gestion')
  await chef.getByRole('button', { name: 'Importer' }).click()
  const fenetre = chef.getByRole('dialog', { name: 'Importer des projets antérieurs' })
  await fenetre.locator('input[type=file]').setInputFiles({ name: 'projets.csv', mimeType: 'text/csv', buffer: Buffer.from(csv, 'utf8') })
  await fenetre.getByRole('button', { name: 'Analyser le fichier' }).click()
  await expect(fenetre.getByText('1 valide(s)')).toBeVisible()
  await expect(fenetre.getByText('titre manquant')).toBeVisible()
  await expect(fenetre.getByText('filière « Réseaux » inconnue dans le département « Génie Informatique »')).toBeVisible()
  await fenetre.getByRole('button', { name: 'Créer 1 fiche(s) en brouillon' }).click()
  await toast(chef, /créé\(s\) en brouillon/)

  await chef.getByRole('tab', { name: 'Brouillons' }).click()
  await expect(chef.getByRole('link', { name: `Pointeuse RFID ${suffixe}` })).toBeVisible()
})
