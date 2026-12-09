import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import type { Utilisateur } from '@/features/auth/types'
import { rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'

function connecteEn(utilisateur: Utilisateur) {
  simulerApi((url) => {
    if (url.endsWith('/me')) return { status: 200, body: { data: utilisateur } }
    if (url.endsWith('/notifications/compteur')) return { status: 200, body: { data: { non_lues: 3 } } }
    return { status: 404, body: {} }
  })
}

describe('Menus propres à chaque acteur', () => {
  it("l'étudiant voit ses rubriques, sans aucune rubrique d'administration", async () => {
    connecteEn(utilisateurDemo({ prenom: 'Amadou', nom_complet: 'Amadou Ouedraogo', type_profil: { code: 'ETUDIANT', libelle: 'Étudiant' } }))
    rendreApplication('/')

    const nav = await screen.findByRole('navigation', { name: 'Navigation principale' })
    for (const libelle of ['Mes équipes', 'Sujets du département', 'Mes idées', 'Projets antérieurs', 'Réunions et comptes rendus']) {
      expect(within(nav).getByRole('link', { name: new RegExp(libelle) })).toBeInTheDocument()
    }
    expect(within(nav).queryByRole('link', { name: /Utilisateurs/ })).not.toBeInTheDocument()
    expect(await screen.findByRole('button', { name: 'Notifications : 3 non lues' })).toBeInTheDocument()
  })

  it('le chef de département a une section dédiée à son département', async () => {
    connecteEn(
      utilisateurDemo({
        prenom: 'Issouf',
        nom_complet: 'Issouf Kaboré',
        type_profil: { code: 'ENSEIGNANT', libelle: 'Enseignant' },
        chef_departement: { departement_id: 'gi', departement: 'Génie Informatique' },
      }),
    )
    rendreApplication('/')

    expect(await screen.findByText('Département Génie Informatique')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Demandes des entreprises/ })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Validation des sujets/ })).toBeInTheDocument()
    await userEvent.setup().click(screen.getByRole('button', { name: 'Menu du compte de Issouf Kaboré' }))
    const menu = screen.getByRole('menu', { name: 'Compte' })
    expect(within(menu).getByText('Chef de département')).toBeInTheDocument()
    expect(within(menu).getByRole('menuitem', { name: /Sécurité et sessions/ })).toBeInTheDocument()
    expect(within(menu).getByRole('menuitem', { name: /Préférences/ })).toBeInTheDocument()
    expect(within(menu).getByRole('menuitem', { name: /Se déconnecter/ })).toBeInTheDocument()
    expect(screen.queryAllByRole('button', { name: /Se déconnecter/ })).toHaveLength(0)
  })

  it('la rubrique active est signalée dans le menu et le fil d’Ariane', async () => {
    connecteEn(utilisateurDemo({ type_profil: { code: 'CSAF', libelle: 'CSAF' } }))
    rendreApplication('/budgets')
    const lien = await screen.findByRole('link', { name: 'Budgets et dépenses' })
    expect(lien).toHaveAttribute('aria-current', 'page')
    expect(screen.getByRole('navigation', { name: "Fil d'Ariane" })).toHaveTextContent('Budgets et dépenses')
  })

  it('une adresse inconnue affiche la page introuvable illustrée', async () => {
    connecteEn(utilisateurDemo())
    rendreApplication('/nexiste-pas')
    expect(await screen.findByRole('heading', { name: 'Page introuvable' })).toBeInTheDocument()
    const section = screen.getByRole('heading', { name: 'Page introuvable' }).closest('section') ?? document.body
    expect(within(section).getByRole('link', { name: /Tableau de bord/ })).toBeInTheDocument()
  })

  it('chaque profil accède à ses rapports et exports', async () => {
    connecteEn(utilisateurDemo({ type_profil: { code: 'CSAF', libelle: 'CSAF' } }))
    rendreApplication('/')

    expect(await screen.findByRole('link', { name: /Rapports et exports/ })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Budgets et dépenses/ })).toBeInTheDocument()
    expect(screen.queryByText('bientôt')).not.toBeInTheDocument()
  })

  it("un écran d'administration est refusé aux autres profils", async () => {
    connecteEn(utilisateurDemo({ type_profil: { code: 'ETUDIANT', libelle: 'Étudiant' } }))
    rendreApplication('/utilisateurs')

    expect(await screen.findByRole('heading', { name: 'Accès réservé' })).toBeInTheDocument()
  })
})
