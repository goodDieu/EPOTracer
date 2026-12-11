import { useState } from 'react'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { rendreApplication, simulerApi, corpsJson, utilisateurDemo } from '@/test/utils'
import { ListeDynamique } from './components/ListeDynamique'
import type { Sujet } from './types'

function Harnais() {
  const [elements, setElements] = useState(['Étudier les capteurs.', ''])
  return <ListeDynamique label="Objectifs spécifiques" aide="Au moins deux." placeholder="…" elements={elements} onChange={setElements} />
}

describe('Liste dynamique', () => {
  it('ajoute, réordonne et supprime des éléments, avec le minimum rappelé', async () => {
    const user = userEvent.setup()
    render(<Harnais />)

    expect(screen.getByText('Encore 1 élément au minimum.')).toBeInTheDocument()
    await user.type(screen.getByLabelText('Objectifs spécifiques, élément 2'), 'Tester le prototype.')
    expect(screen.getByText('2 éléments.')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Ajouter' }))
    expect(screen.getByLabelText('Objectifs spécifiques, élément 3')).toHaveValue('')

    await user.click(screen.getByRole('button', { name: "Monter l'élément 2" }))
    expect(screen.getByLabelText('Objectifs spécifiques, élément 1')).toHaveValue('Tester le prototype.')

    await user.click(screen.getByRole('button', { name: "Supprimer l'élément 1" }))
    expect(screen.getByLabelText('Objectifs spécifiques, élément 1')).toHaveValue('Étudier les capteurs.')
    expect(screen.getByText('Encore 1 élément au minimum.')).toBeInTheDocument()
  })
})

const enseignant = utilisateurDemo({ prenom: 'Awa', nom: 'Traoré', nom_complet: 'Awa Traoré', type_profil: { code: 'ENSEIGNANT', libelle: 'Enseignant' } })

function sujet(surcharges: Partial<Sujet> = {}): Sujet {
  return {
    id: 'sujet-1',
    titre: 'Optimisation du rendement photovoltaïque',
    origine: { code: 'ENSEIGNANT', libelle: 'Enseignant · Awa Traoré' },
    statut: { code: 'BROUILLON', libelle: 'Brouillon' },
    type_projet: { code: 'PFA', libelle: "Projet de fin d'année" },
    nature: { code: 'ACADEMIQUE', libelle: 'Projet académique' },
    departement: { id: 'gi', nom: 'Génie Informatique', institut: 'Institut du Génie Informatique et Télécommunications (IGIT)' },
    version: 0,
    motif_refus: null,
    fiche: {
      auteurs: ['Awa Traoré'],
      description: 'Système intelligent.',
      objectif_general: 'Optimiser le rendement.',
      objectifs_specifiques: ['Étudier.', 'Concevoir.'],
      taches: ['Rechercher.', 'Développer.'],
      mots_cles: ['Photovoltaïque', 'IA'],
      niveau_etude: { code: 'CYCLE_INGENIEUR_1', libelle: 'Première année – Cycle Ingénieur' },
      filiere: null,
      competences: 'Programmation',
      bibliographies: ['Messenger, R. Photovoltaic Systems Engineering, CRC Press, 2010.', 'Site web : IEA – https://www.iea.org'],
    },
    encadrants: [],
    equipe: null,
    projet_source: null,
    soumis_le: null,
    modifie_le: '2026-12-09T08:00:00Z',
    specification: null,
    permissions: { modifier: true, soumettre: true, evaluer: false, encadrer: true, choisir: false, specification: false },
    ...surcharges,
  }
}

describe('Fiche de projet', () => {
  it('prévisualise la fiche au format du modèle puis la soumet', async () => {
    const user = userEvent.setup()
    let soumis = false
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: enseignant } }
      if (url.endsWith('/etablissement'))
        return {
          status: 200,
          body: {
            data: {
              nom: 'École Polytechnique de Ouagadougou',
              ministere: "Ministère de l'Enseignement supérieur",
              secretariat: 'Secrétariat Général',
              direction: 'Direction Générale',
              direction_adjointe: null,
              pays: 'Burkina Faso',
              devise: 'Unité - Progrès - Justice',
              logo_url: null,
              annee_ouverte: '2025-2026',
            },
          },
        }
      if (url.endsWith('/sujets/sujet-1/soumettre')) {
        soumis = true
        return { status: 200, body: { message: 'Fiche soumise au département.', data: sujet({ statut: { code: 'SOUMIS', libelle: 'Soumis' } }) } }
      }
      if (url.endsWith('/sujets/sujet-1') && init.method === 'PATCH') return { status: 200, body: { data: sujet() } }
      if (url.endsWith('/sujets/sujet-1')) return { status: 200, body: { data: soumis ? sujet({ statut: { code: 'SOUMIS', libelle: 'Soumis' } }) : sujet() } }
      if (url.includes('/references/')) return { status: 200, body: { data: [] } }
      if (url.endsWith('/historique')) return { status: 200, body: { data: [] } }
      if (url.includes('/sujets/similaires')) return { status: 200, body: { data: { sujets: [], projets: [] } } }
      return { status: 404, body: {} }
    })
    rendreApplication('/sujets/sujet-1/modifier')

    const apercu = await screen.findByRole('button', { name: 'Prévisualiser' })
    await waitFor(() => {
      expect(apercu).toBeEnabled()
    })
    await user.click(apercu)

    const fiche = await screen.findByRole('article', { name: 'Aperçu de la fiche de projet' })
    expect(within(fiche).getByText('PROJET DE FIN D’ANNÉE (PFA)')).toBeInTheDocument()
    expect(within(fiche).getByText('Titre du projet : Optimisation du rendement photovoltaïque')).toBeInTheDocument()
    expect(within(fiche).getByText('Photovoltaïque ; IA')).toBeInTheDocument()
    expect(within(fiche).getByText('[2] Site web : IEA – https://www.iea.org')).toBeInTheDocument()
    expect(within(fiche).getByText('Institut du Génie Informatique et Télécommunications (IGIT)')).toBeInTheDocument()
    expect(within(fiche).getByText('Année universitaire 2025 – 2026')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Confirmer et soumettre' }))
    expect(await screen.findByText('Fiche soumise au département.')).toBeInTheDocument()
    expect(corpsJson(appels.find((a) => a.init.method === 'PATCH'))).toMatchObject({ mots_cles: ['Photovoltaïque', 'IA'] })
  })

  it("la prévisualisation reste bloquée tant qu'une rubrique manque", async () => {
    simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: enseignant } }
      if (url.endsWith('/sujets/sujet-1')) return { status: 200, body: { data: sujet({ fiche: { ...sujet().fiche, bibliographies: ['Une seule référence.'] } }) } }
      if (url.includes('/sujets/similaires')) return { status: 200, body: { data: { sujets: [], projets: [] } } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/sujets/sujet-1/modifier')

    expect(await screen.findByRole('button', { name: 'Prévisualiser' })).toBeDisabled()
    expect(screen.getByText('Complétez toutes les rubriques pour prévisualiser la fiche.')).toBeInTheDocument()
    expect(screen.getByText(': à compléter', { selector: 'li span.sr-only', exact: false })).toBeInTheDocument()
    expect(screen.getByText('Bibliographies', { selector: 'li span' })).toBeInTheDocument()
  })

  it('signale les projets similaires pendant la saisie du titre', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: enseignant } }
      if (url.includes('/sujets/similaires')) {
        return {
          status: 200,
          body: {
            data: {
              sujets: [{ id: 's-2', titre: 'Station météo connectée', statut: { code: 'DISPONIBLE', libelle: 'Disponible' }, departement: 'Génie Informatique', raisons: ['Titre proche'] }],
              projets: [{ id: 'p-1', titre: 'Station météorologique solaire', annee: '2024-2025', raisons: ['Mots clés communs : météo'] }],
            },
          },
        }
      }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/sujets/nouveau')

    expect(await screen.findByText(/Saisissez le titre ou les mots clés/)).toBeInTheDocument()
    await user.type(await screen.findByLabelText('Titre du projet'), 'Station meteo')

    expect(await screen.findByRole('link', { name: 'Station météorologique solaire' }, { timeout: 3000 })).toHaveAttribute('href', '/projets/p-1')
    expect(screen.getByText('Année 2024-2025 · Mots clés communs : météo')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Station météo connectée' })).toHaveAttribute('href', '/sujets/s-2')
    // Une seule requête après la pause de frappe, pas une par touche.
    const recherches = appels.filter((a) => a.url.includes('/sujets/similaires'))
    expect(recherches.length).toBeLessThanOrEqual(2)
    expect(recherches.at(-1)?.url).toContain('titre=Station+meteo')
  })
})

