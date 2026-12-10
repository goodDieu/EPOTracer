import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { corpsJson, rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'
import type { ListeAchat } from './types'

const csaf = utilisateurDemo({ id: 'csaf-1', prenom: 'Salif', nom: 'Ouattara', nom_complet: 'Salif Ouattara', type_profil: { code: 'CSAF', libelle: 'CSAF' } })
const page = <T,>(data: T[]) => ({ data, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })
const budget = { budget: 30000, engage: 0, depense_reelle: 0, depense_ecole: 0, achats_personnels: 0, en_attente: 37500, restant: 30000, depassement: 0 }

function liste(surcharges: Partial<ListeAchat> = {}): ListeAchat {
  return {
    id: 'liste-1',
    version: 1,
    type: { code: 'PRINCIPALE', libelle: 'Principale' },
    statut: { code: 'SOUMISE', libelle: 'Soumise au CSAF' },
    projet: { id: 'p-1', titre: 'Optimisation photovoltaïque', equipe: 'Solaire Connect', equipe_id: 'e-1', laboratoire: 'LEE', type_projet: 'PFA' },
    redacteur: 'Amadou Ouedraogo',
    agent: null,
    soumise_le: '2026-12-01T09:00:00Z',
    decidee_le: null,
    motif_rejet: null,
    commentaire_csaf: null,
    total_estime: 37500,
    total_valide: null,
    transmise: false,
    lignes: [
      {
        id: 'l-1',
        designation: 'Pyranomètre SP-110',
        modele: null,
        quantite_demandee: 2,
        quantite_accordee: null,
        prix_unitaire: 15000,
        total: 30000,
        total_accorde: null,
        justification: null,
        statut: { code: 'EN_ATTENTE', libelle: 'En attente' },
        motif_refus: null,
      },
      {
        id: 'l-2',
        designation: 'Capteur INA219',
        modele: null,
        quantite_demandee: 3,
        quantite_accordee: null,
        prix_unitaire: 2500,
        total: 7500,
        total_accorde: null,
        justification: null,
        statut: { code: 'EN_ATTENTE', libelle: 'En attente' },
        motif_refus: null,
      },
    ],
    amendements: [],
    permissions: { modifier: false, decider: true, transmettre: false },
    ...surcharges,
  }
}

describe('Listes d’achat (CSAF)', () => {
  it('accorde les quantités ligne par ligne ; un refus doit être motivé', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: csaf } }
      if (url.includes('/budget')) return { status: 200, body: { data: budget } }
      if (url.includes('/listes-achat/liste-1/decision')) return { status: 200, body: { message: 'Liste validée.', data: liste() } }
      if (url.includes('/listes-achat')) return { status: 200, body: page([liste()]) }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/listes-achat')

    await user.click(await screen.findByRole('button', { name: /Solaire Connect/ }))
    const modale = await screen.findByRole('dialog')
    expect((await within(modale).findAllByText('30 000 FCFA')).length).toBeGreaterThan(0)

    const quantite2 = within(modale).getByLabelText('Quantité accordée (Capteur INA219)')
    await user.clear(quantite2)
    await user.type(quantite2, '0')
    await user.click(within(modale).getByRole('button', { name: /Valider/ }))
    expect(within(modale).getByText('Motif obligatoire.')).toBeInTheDocument()
    expect(appels.some((a) => a.url.includes('/decision'))).toBe(false)

    await user.type(within(modale).getByLabelText('Motif du refus'), 'Hors budget.')
    expect(within(modale).getByRole('button', { name: /^Valider \(30\s000 FCFA\)$/ })).toBeInTheDocument()
    await user.click(within(modale).getByRole('button', { name: /^Valider \(30\s000 FCFA\)$/ }))
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.includes('/decision')))).toEqual({
        decision: 'VALIDER',
        commentaire: '',
        lignes: [
          { id: 'l-1', quantite_accordee: 2 },
          { id: 'l-2', quantite_accordee: 0, motif_refus: 'Hors budget.' },
        ],
      })
    })
  })

  it('le rejet d’une liste exige un motif', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: csaf } }
      if (url.includes('/budget')) return { status: 200, body: { data: budget } }
      if (url.includes('/decision')) return { status: 200, body: { message: 'Liste rejetée.', data: liste() } }
      if (url.includes('/listes-achat')) return { status: 200, body: page([liste()]) }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/listes-achat')
    await user.click(await screen.findByRole('button', { name: /Solaire Connect/ }))
    const modale = await screen.findByRole('dialog')
    await user.click(within(modale).getByRole('tab', { name: 'Rejeter' }))
    await user.click(within(modale).getByRole('button', { name: 'Rejeter la liste' }))
    expect(within(modale).getByText('Motif obligatoire (5 caractères au moins).')).toBeInTheDocument()
    await user.type(within(modale).getByLabelText('Motif du rejet'), 'Articles sans lien avec le sujet.')
    await user.click(within(modale).getByRole('button', { name: 'Rejeter la liste' }))
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.includes('/decision')))).toEqual({ decision: 'REJETER', motif_rejet: 'Articles sans lien avec le sujet.' })
    })
  })
})
