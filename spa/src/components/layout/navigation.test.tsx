import { screen, within } from '@testing-library/react'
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
    expect(screen.getAllByText('Chef de département').length).toBeGreaterThan(0)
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
