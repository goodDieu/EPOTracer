import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { rendreComposant } from '@/test/rendu'
import { corpsJson, simulerApi } from '@/test/utils'
import { EquipeCard } from './components/EquipeCard'
import { grilleEquipes } from './grille'
import { MesEquipesPage } from './pages/MesEquipesPage'
import type { Equipe } from './types'

function equipe(surcharges: Partial<Equipe> = {}): Equipe {
  return {
    id: 'eq-1',
    nom: 'Les Bâtisseurs',
    type_projet: { code: 'PFA', libelle: "Projet de fin d'année" },
    statut: { code: 'ACTIVE', libelle: 'Active' },
    annee: '2025-2026',
    departement: { id: 'gi', nom: 'Génie Informatique' },
    classe: { id: 'ci1', nom: 'CI1 GI', filiere: 'Génie Logiciel' },
    chef: { id: 'u-amadou', nom_complet: 'Amadou Ouedraogo' },
    membres: [
      {
        id: 'm-1',
        utilisateur_id: 'u-amadou',
        nom_complet: 'Amadou Ouedraogo',
        prenom: 'Amadou',
        nom: 'Ouedraogo',
        role: { code: 'CHEF', libelle: "Chef d'équipe" },
        depuis: '2026-11-02T10:00:00Z',
        moi: true,
      },
      {
        id: 'm-2',
        utilisateur_id: 'u-fatimata',
        nom_complet: 'Fatimata Kaboré',
        prenom: 'Fatimata',
        nom: 'Kaboré',
        role: { code: 'MEMBRE', libelle: 'Membre' },
        depuis: '2026-11-03T10:00:00Z',
        moi: false,
      },
    ],
    invitations: [{ id: 'm-3', nom_complet: 'Drissa Yaméogo', envoyee_le: '2026-11-04T10:00:00Z' }],
    encadrants: [],
    sujet: null,
    taille_max: 4,
    places_restantes: 1,
    cree_le: '2026-11-02T10:00:00Z',
    je_suis_chef: true,
    ...surcharges,
  }
}

describe('Cartes des équipes', () => {
  it('la grille s’adapte au nombre d’équipes', () => {
    expect(grilleEquipes(1)).toBe('grid grid-cols-1')
    expect(grilleEquipes(2)).toContain('lg:grid-cols-2')
    expect(grilleEquipes(5)).toContain('2xl:grid-cols-3')
  })

  it('affiche chef, membres, invitations et les actions du chef', () => {
    simulerApi(() => ({ status: 404, body: {} }))
    rendreComposant(<EquipeCard equipe={equipe()} />)

    const carte = screen.getByRole('article', { name: 'Équipe Les Bâtisseurs' })
    expect(within(carte).getByText('Membres · 2/4')).toBeInTheDocument()
    expect(within(carte).getByText('(vous)')).toBeInTheDocument()
    expect(within(carte).getByText('Drissa Yaméogo')).toBeInTheDocument()
    expect(within(carte).getByRole('button', { name: "Désigner Fatimata Kaboré comme chef d'équipe" })).toBeInTheDocument()
    expect(within(carte).getByRole('button', { name: "Retirer Fatimata Kaboré de l'équipe" })).toBeInTheDocument()
    expect(within(carte).getByRole('button', { name: 'Inviter' })).toBeInTheDocument()
    expect(within(carte).getByText("L'encadrant sera connu dès que l'équipe aura choisi son sujet.")).toBeInTheDocument()
    expect(carte.textContent).not.toMatch(/u-amadou|eq-1/)
  })

  it('un simple membre ne voit pas les actions de gestion', () => {
    simulerApi(() => ({ status: 404, body: {} }))
    rendreComposant(<EquipeCard equipe={equipe({ je_suis_chef: false, invitations: [] })} />)

    expect(screen.queryByRole('button', { name: /Retirer/ })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Dissoudre/ })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: "Quitter l'équipe" })).toBeInTheDocument()
  })
})

describe('Espace « Mes équipes »', () => {
  it('rejoindre une équipe depuis une invitation reçue', async () => {
    const user = userEvent.setup()
    let acceptee = false
    const appels = simulerApi((url) => {
      if (url.endsWith('/equipes'))
        return {
          status: 200,
          body: {
            data: acceptee ? [equipe({ je_suis_chef: false })] : [],
            meta: { creation: { possible: !acceptee, raison: acceptee ? 'Vous faites déjà partie d’une équipe pour l’année 2025-2026.' : null, annee: '2025-2026' } },
          },
        }
      if (url.endsWith('/invitations'))
        return {
          status: 200,
          body: {
            data: acceptee
              ? []
              : [
                  {
                    id: 'inv-1',
                    equipe: { id: 'eq-1', nom: 'Les Bâtisseurs', type_projet: "Projet de fin d'année", classe: 'CI1 GI', membres: ['Amadou Ouedraogo'] },
                    invite_par: 'Amadou Ouedraogo',
                    envoyee_le: '2026-11-04T10:00:00Z',
                  },
                ],
          },
        }
      if (url.endsWith('/invitations/inv-1/reponse')) {
        acceptee = true
        return { status: 200, body: { message: "Bienvenue dans l'équipe « Les Bâtisseurs » !" } }
      }
      return { status: 404, body: {} }
    })
    rendreComposant(<MesEquipesPage />)

    expect(await screen.findByText('Amadou Ouedraogo vous invite dans « Les Bâtisseurs »')).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: "Vous n'avez pas encore d'équipe" })).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Rejoindre' }))

    expect(await screen.findByText("Bienvenue dans l'équipe « Les Bâtisseurs » !")).toBeInTheDocument()
    expect(await screen.findByRole('article', { name: 'Équipe Les Bâtisseurs' })).toBeInTheDocument()
    expect(corpsJson(appels.find((a) => a.url.endsWith('/reponse')))).toEqual({ accepter: true })
  })

  it('créer une équipe puis inviter un camarade', async () => {
    const user = userEvent.setup()
    let creee = false
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/equipes') && init.method === 'POST') {
        creee = true
        return { status: 201, body: { message: 'Équipe « Les Bâtisseurs » créée. Vous en êtes le chef.', data: equipe() } }
      }
      if (url.endsWith('/equipes'))
        return {
          status: 200,
          body: { data: creee ? [equipe({ membres: equipe().membres.slice(0, 1), invitations: [] })] : [], meta: { creation: { possible: !creee, raison: null, annee: '2025-2026' } } },
        }
      if (url.endsWith('/equipes/eq-1/invitations')) return { status: 200, body: { message: 'Invitation envoyée à Awa Traoré.', data: equipe() } }
      if (url.endsWith('/invitations')) return { status: 200, body: { data: [] } }
      if (url.includes('/equipes/eq-1/invitables')) return { status: 200, body: { data: [{ id: 'u-awa', libelle: 'Awa Traoré' }] } }
      return { status: 404, body: {} }
    })
    rendreComposant(<MesEquipesPage />)

    const [creer] = await screen.findAllByRole('button', { name: 'Créer une équipe' })
    if (!creer) throw new Error('Bouton de création absent')
    await user.click(creer)
    await user.type(screen.getByLabelText("Nom de l'équipe"), 'Les Bâtisseurs')
    await user.click(screen.getByRole('button', { name: "Créer l'équipe" }))
    expect(await screen.findByText('Équipe « Les Bâtisseurs » créée. Vous en êtes le chef.')).toBeInTheDocument()
    expect(corpsJson(appels.find((a) => a.url.endsWith('/equipes') && a.init.method === 'POST'))).toEqual({ nom: 'Les Bâtisseurs', type_projet: 'PFA' })

    await user.click(await screen.findByRole('button', { name: 'Inviter' }))
    await user.click(await screen.findByRole('option', { name: 'Awa Traoré' }))
    await user.click(screen.getByRole('button', { name: "Envoyer l'invitation" }))
    expect(await screen.findByText('Invitation envoyée à Awa Traoré.')).toBeInTheDocument()
    expect(corpsJson(appels.find((a) => a.url.endsWith('/equipes/eq-1/invitations')))).toEqual({ etudiant_id: 'u-awa' })
  })

  it('une action sensible demande confirmation', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) => {
      if (url.endsWith('/equipes'))
        return { status: 200, body: { data: [equipe()], meta: { creation: { possible: false, raison: 'Vous faites déjà partie d’une équipe pour l’année 2025-2026.', annee: '2025-2026' } } } }
      if (url.endsWith('/invitations')) return { status: 200, body: { data: [] } }
      return { status: 404, body: {} }
    })
    rendreComposant(<MesEquipesPage />)

    await user.click(await screen.findByRole('button', { name: "Retirer Fatimata Kaboré de l'équipe" }))
    expect(screen.getByRole('heading', { name: "Retirer un membre de l'équipe" })).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Annuler' }))
    await waitFor(() => {
      expect(appels.some((a) => a.url.includes('/membres/'))).toBe(false)
    })
  })

  it("une équipe d'une année clôturée n'empêche pas d'en créer une nouvelle", async () => {
    simulerApi((url) => {
      if (url.endsWith('/equipes')) return { status: 200, body: { data: [equipe({ annee: '2024-2025' })], meta: { creation: { possible: true, raison: null, annee: '2025-2026' } } } }
      if (url.endsWith('/invitations')) return { status: 200, body: { data: [] } }
      return { status: 404, body: {} }
    })
    rendreComposant(<MesEquipesPage />)
    expect(await screen.findByRole('button', { name: 'Créer une équipe' })).toBeInTheDocument()
    expect(screen.getByText(/appartiennent à une année clôturée/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: "Retirer Fatimata Kaboré de l'équipe" })).not.toBeInTheDocument()
  })
})
