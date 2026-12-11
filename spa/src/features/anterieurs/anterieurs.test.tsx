import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'

const etudiant = utilisateurDemo({ prenom: 'Awa', nom: 'Ouédraogo', nom_complet: 'Awa Ouédraogo', type_profil: { code: 'ETUDIANT', libelle: 'Étudiant' } })
const chef = utilisateurDemo({
  prenom: 'Issouf',
  nom: 'Kaboré',
  nom_complet: 'Issouf Kaboré',
  type_profil: { code: 'ENSEIGNANT', libelle: 'Enseignant' },
  chef_departement: { departement_id: 'dep-gi', departement: 'Génie Informatique' },
})

const page = {
  data: [
    {
      id: 'arc-1',
      nature: 'ARCHIVE',
      titre: 'Station météo connectée',
      annee: '2022-2023',
      departement: { id: 'dep-gi', nom: 'Génie Informatique' },
      type_projet: 'PFA',
      etat_prototype: { code: 'PARTIEL', libelle: 'Partiellement fonctionnel' },
      mots_cles: ['météo', 'IoT'],
      resume: 'Mesure de la température et de l’humidité.',
    },
    {
      id: 'prj-1',
      nature: 'PROJET',
      titre: 'Serre connectée',
      annee: '2024-2025',
      departement: { id: 'dep-gi', nom: 'Génie Informatique' },
      type_projet: 'PFA',
      etat_prototype: null,
      mots_cles: [],
      resume: null,
    },
  ],
  meta: { current_page: 1, last_page: 1, per_page: 20, total: 2 },
  filtres: {
    annees: ['2024-2025', '2022-2023'],
    departements: [
      { id: 'dep-ge', nom: 'Génie Électrique' },
      { id: 'dep-gi', nom: 'Génie Informatique' },
    ],
    mon_departement: 'dep-gi',
  },
}

describe('Projets antérieurs', () => {
  it('présélectionne le département de l’étudiant, permet de voir toute l’école et distingue les archives', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: etudiant } }
      if (url.includes('/base-connaissances')) return { status: 200, body: page }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/projets-anterieurs')

    const lienArchive = await screen.findByRole('link', { name: 'Station météo connectée' })
    expect(lienArchive).toHaveAttribute('href', '/projets-anterieurs/archives/arc-1')
    expect(screen.getByRole('link', { name: 'Serre connectée' })).toHaveAttribute('href', '/projets/prj-1')
    expect(screen.getByText('Archive')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Importer' })).not.toBeInTheDocument()
    await waitFor(() => {
      expect(appels.some((a) => a.url.includes('/base-connaissances') && a.url.includes('departement_id=dep-gi'))).toBe(true)
    })

    await user.selectOptions(screen.getByLabelText('Département'), 'tous')
    await waitFor(() => {
      const derniere = appels.filter((a) => a.url.includes('/base-connaissances')).at(-1)
      expect(derniere?.url).not.toContain('departement_id')
    })
  })

  it('le chef importe un fichier : aperçu des erreurs et doublons, puis création en brouillon', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: chef } }
      if (url.includes('/projets-archives/imports/imp-1/confirmer')) return { status: 200, body: { message: '1 projet(s) antérieur(s) créé(s) en brouillon : complétez-les puis publiez-les.', data: { crees: 1 } } }
      if (url.endsWith('/projets-archives/imports') && init.method === 'POST') {
        return {
          status: 201,
          body: {
            data: {
              id: 'imp-1',
              nom_fichier: 'projets.csv',
              resume: { total: 3, valides: 1, erreurs: 1, doublons: 1 },
              lignes: [
                { ligne: 2, titre: 'Robot suiveur', annee: '2022-2023', departement: 'Génie Informatique', statut: 'VALIDE', erreurs: [] },
                { ligne: 3, titre: '', annee: '2022-2023', departement: 'Génie Informatique', statut: 'ERREUR', erreurs: ['titre manquant'] },
                { ligne: 4, titre: 'Irrigation', annee: '2022-2023', departement: 'Génie Informatique', statut: 'DOUBLON', erreurs: ['déjà présent'] },
              ],
            },
          },
        }
      }
      if (url.includes('/projets-archives')) return { status: 200, body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/projets-anterieurs/gestion')

    await user.click(await screen.findByRole('button', { name: 'Importer' }))
    const fenetre = await screen.findByRole('dialog', { name: 'Importer des projets antérieurs' })
    await user.upload(within(fenetre).getByLabelText(/Choisir le fichier à importer/), new File(['titre;annee'], 'projets.csv', { type: 'text/csv' }))
    await user.click(within(fenetre).getByRole('button', { name: 'Analyser le fichier' }))

    expect(await within(fenetre).findByText('1 valide(s)')).toBeInTheDocument()
    expect(within(fenetre).getByText('titre manquant')).toBeInTheDocument()
    expect(within(fenetre).getByText('Doublon')).toBeInTheDocument()
    await user.click(within(fenetre).getByRole('button', { name: 'Créer 1 fiche(s) en brouillon' }))
    await waitFor(() => {
      expect(appels.some((a) => a.url.includes('/projets-archives/imports/imp-1/confirmer'))).toBe(true)
    })
    expect(await screen.findByText(/créé\(s\) en brouillon/)).toBeInTheDocument()
  })
})
