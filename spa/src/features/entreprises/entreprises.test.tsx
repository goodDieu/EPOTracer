import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { corpsJson, rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'

const representant = utilisateurDemo({ id: 'rep-1', prenom: 'Mamadou', nom: 'Diallo', nom_complet: 'Mamadou Diallo', type_profil: { code: 'ENTREPRISE', libelle: 'Entreprise' } })
const grille = {
  id: 'g-1',
  intitule: 'Grille PFA',
  version: '1',
  actif: true,
  utilisee: false,
  criteres: [
    { id: 'c-1', intitule: 'Prototype', description: null, bareme: 20, poids: 60 },
    { id: 'c-2', intitule: 'Rapport', description: null, bareme: 10, poids: 40 },
  ],
}
const parraine = {
  id: 'p-1',
  titre: 'Optimisation photovoltaïque',
  type_projet: 'PFA',
  departement: 'Génie Informatique',
  equipe: 'Solaire Connect',
  statut: { code: 'SOUTENU', libelle: 'Soutenu', avancement: 90 },
  encadrants: ['Awa Traoré'],
  livrables: 1,
  evaluation: null,
  evaluable: true,
}

describe('Espace entreprise', () => {
  it('évalue un projet parrainé : note globale estimée puis publication', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: representant } }
      if (url.includes('/projets-parraines')) return { status: 200, body: { data: [parraine] } }
      if (url.includes('/grilles-evaluation')) return { status: 200, body: { data: [grille] } }
      if (url.includes('/evaluations')) return { status: 200, body: { data: [] } }
      if (url.includes('/evaluation')) return { status: 200, body: { message: 'Évaluation publiée.', data: { note_globale: 15.6 } } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/projets-suivis')

    await user.click(await screen.findByRole('button', { name: 'Évaluer' }))
    const modale = await screen.findByRole('dialog')
    await user.type(await within(modale).findByLabelText('Note / 20'), '16')
    await user.type(within(modale).getByLabelText('Note / 10'), '7.5')
    expect(within(modale).getByText('15,60 / 20')).toBeInTheDocument()
    await user.click(within(modale).getByRole('button', { name: "Publier l'évaluation" }))
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.endsWith('/projets/p-1/evaluation')))).toEqual({
        grille_id: 'g-1',
        publier: true,
        commentaire: '',
        notes: [
          { critere_id: 'c-1', note: 16 },
          { critere_id: 'c-2', note: 7.5 },
        ],
      })
    })
  })

  it('un export volumineux est annoncé comme préparé en arrière-plan', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: representant } }
      if (url.includes('/rapports/types')) return { status: 200, body: { data: [{ code: 'projets', libelle: 'Projets', description: 'Projets parrainés.' }] } }
      if (url.endsWith('/exports') && init.method === 'POST') {
        return {
          status: 202,
          body: {
            message: 'Export volumineux (900 lignes) : vous serez prévenu dès qu’il sera prêt.',
            data: {
              id: 'e-1',
              type: { code: 'projets', libelle: 'Projets' },
              format: 'xlsx',
              statut: { code: 'EN_ATTENTE', libelle: 'En préparation' },
              nom: null,
              lignes: null,
              erreur: null,
              date: '2026-12-09T10:00:00Z',
              termine_le: null,
            },
          },
        }
      }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/exports')
    await user.click(await screen.findByRole('button', { name: 'Exporter' }))
    await user.click(screen.getByRole('menuitem', { name: 'Excel' }))
    expect(await screen.findByText(/vous serez prévenu/)).toBeInTheDocument()
    expect(corpsJson(appels.find((a) => a.url.endsWith('/exports') && a.init.method === 'POST'))).toEqual({ type: 'projets', format: 'xlsx' })
  })
})
