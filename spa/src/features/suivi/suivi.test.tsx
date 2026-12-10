import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { corpsJson, rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'
import type { Rencontre } from './types'

const enseignant = utilisateurDemo({ id: 'ens-1', prenom: 'Awa', nom: 'Traoré', nom_complet: 'Awa Traoré', type_profil: { code: 'ENSEIGNANT', libelle: 'Enseignant' } })
const etudiant = utilisateurDemo({ id: 'etu-1', prenom: 'Amadou', nom: 'Ouedraogo', nom_complet: 'Amadou Ouedraogo', type_profil: { code: 'ETUDIANT', libelle: 'Étudiant' } })
const chef = utilisateurDemo({ ...enseignant, chef_departement: { departement_id: 'gi', departement: 'GI' } })

function rencontre(surcharges: Partial<Rencontre> = {}): Rencontre {
  return {
    id: 'r-1',
    objet: "Point d'avancement",
    forme: { code: 'PRESENTIEL', libelle: 'En présentiel' },
    lieu: 'Salle B12',
    statut: { code: 'TERMINEE', libelle: 'Terminée' },
    date_prevue: '2026-12-01T09:00:00Z',
    date_initiale: '2026-12-01T09:00:00Z',
    date_effective: '2026-12-01T09:00:00Z',
    motif_report: null,
    motif_annulation: null,
    projet: { id: 'p-1', titre: 'Station météo connectée', equipe: 'Les Bâtisseurs' },
    enseignant: { id: 'ens-1', nom_complet: 'Awa Traoré' },
    demandee_par: 'Amadou Ouedraogo',
    participants: [{ id: 'etu-1', nom_complet: 'Amadou Ouedraogo', present: true }],
    compte_rendu: {
      statut: { code: 'SOUMIS', libelle: 'Soumis' },
      revision: 1,
      grandes_lignes: 'Revue du prototype.',
      recommandations: null,
      suggestions: null,
      remarques: null,
      constat: null,
      etat_satisfaction: null,
      commentaire_enseignant: null,
      redacteur: 'Amadou Ouedraogo',
      modifie_le: '2026-12-01T12:00:00Z',
      versions: [],
    },
    permissions: { reporter: false, annuler: false, terminer: false, rediger: false, examiner: true },
    ...surcharges,
  }
}

function roleDuMembre2(modale: HTMLElement): HTMLElement {
  return within(modale).getByLabelText('Rôle', { selector: '#jury-role-1' })
}

const page = <T,>(data: T[]) => ({ data, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } })

describe('Réunions et comptes rendus', () => {
  it("l'encadrant ne peut demander une modification sans commentaire, puis approuve", async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: enseignant } }
      if (url.includes('/rencontres/r-1/compte-rendu/examen')) return { status: 200, body: { data: rencontre() } }
      if (url.includes('/rencontres')) return { status: 200, body: page([rencontre()]) }
      if (url.includes('/projets')) return { status: 200, body: page([]) }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/reunions?periode=passees')

    const carte = await screen.findByRole('article', { name: "Rencontre Point d'avancement" })
    expect(within(carte).getByText('Soumis')).toBeInTheDocument()
    await user.click(within(carte).getByRole('button', { name: 'Examiner le compte rendu' }))

    const modale = await screen.findByRole('dialog')
    expect(within(modale).getByText('Revue du prototype.')).toBeInTheDocument()
    await user.click(within(modale).getByRole('button', { name: 'Demander une modification' }))
    expect(within(modale).getByText('Expliquez ce qui doit être modifié.')).toBeInTheDocument()
    expect(appels.some((a) => a.url.includes('/examen'))).toBe(false)

    await user.click(within(modale).getByRole('button', { name: 'Approuver' }))
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.includes('/examen')))).toEqual({ decision: 'APPROUVE', commentaire: '' })
    })
  })

  it("l'étudiant rédige le compte rendu et le soumet", async () => {
    const user = userEvent.setup()
    const aRediger = rencontre({ compte_rendu: null, permissions: { reporter: false, annuler: false, terminer: false, rediger: true, examiner: false } })
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: etudiant } }
      if (url.includes('/rencontres/r-1/')) return { status: 200, body: { data: aRediger } }
      if (url.includes('/rencontres')) return { status: 200, body: page([aRediger]) }
      if (url.includes('/projets')) return { status: 200, body: page([]) }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/reunions?periode=passees')

    await user.click(await screen.findByRole('button', { name: 'Rédiger le compte rendu' }))
    const modale = await screen.findByRole('dialog')
    await user.click(within(modale).getByRole('button', { name: "Soumettre à l'encadrant" }))
    expect(await within(modale).findByText('Résumez les grandes lignes (10 caractères au moins).')).toBeInTheDocument()

    await user.type(within(modale).getByLabelText('Grandes lignes'), 'Revue du prototype et commande des capteurs.')
    await user.click(within(modale).getByRole('button', { name: "Soumettre à l'encadrant" }))
    await waitFor(() => {
      expect(appels.some((a) => a.url.endsWith('/rencontres/r-1/compte-rendu/soumettre'))).toBe(true)
    })
    const enregistrement = appels.find((a) => a.url.endsWith('/rencontres/r-1/compte-rendu') && a.init.method === 'PUT')
    expect(corpsJson(enregistrement)).toMatchObject({ grandes_lignes: 'Revue du prototype et commande des capteurs.' })
  })
})

describe('Soutenances', () => {
  it('le chef compose un jury avec exactement un président', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: chef } }
      if (url.includes('/soutenances')) return { status: 200, body: page([]) }
      if (url.includes('/projets')) {
        return {
          status: 200,
          body: page([
            {
              id: 'p-1',
              titre: 'Station météo connectée',
              statut: { code: 'REALISATION', libelle: 'En réalisation', avancement: 70 },
              equipe: { id: 'e', nom: 'Les Bâtisseurs', classe: null, membres: [] },
            },
          ]),
        }
      }
      if (url.includes('/references/enseignants'))
        return {
          status: 200,
          body: {
            data: [
              { id: 'ens-1', libelle: 'Awa Traoré' },
              { id: 'ens-2', libelle: 'Paul Zongo' },
            ],
          },
        }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/soutenances')

    await user.click(await screen.findByRole('button', { name: 'Planifier une soutenance' }))
    const modale = await screen.findByRole('dialog')
    await user.type(within(modale).getByLabelText('Date et heure'), '2030-06-15T09:00')
    await user.type(within(modale).getByLabelText('Lieu'), 'Amphi A')
    await waitFor(() => {
      expect(within(modale).getAllByRole('option', { name: 'Paul Zongo' })).toHaveLength(2)
    })
    await user.selectOptions(within(modale).getByLabelText('Membre 1'), 'ens-1')
    await user.selectOptions(within(modale).getByLabelText('Membre 2'), 'ens-2')
    await user.selectOptions(roleDuMembre2(modale), 'PRESIDENT')
    await user.click(within(modale).getByRole('button', { name: 'Planifier' }))
    expect(within(modale).getByText('Le jury compte exactement un président.')).toBeInTheDocument()
    expect(appels.some((a) => a.url.endsWith('/projets/p-1/soutenance'))).toBe(false)

    await user.selectOptions(roleDuMembre2(modale), 'EXAMINATEUR')
    await user.click(within(modale).getByRole('button', { name: 'Planifier' }))
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.endsWith('/projets/p-1/soutenance')))).toMatchObject({
        lieu: 'Amphi A',
        jury: [
          { enseignant_id: 'ens-1', role: 'PRESIDENT' },
          { enseignant_id: 'ens-2', role: 'EXAMINATEUR' },
        ],
      })
    })
  })
})
