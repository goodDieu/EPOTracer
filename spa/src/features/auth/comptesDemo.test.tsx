import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { rendreApplication, simulerApi } from '@/test/utils'

describe('Comptes de démonstration', () => {
  it('en mode démo, un clic sur un compte remplit l’adresse, sans jamais afficher de mot de passe', async () => {
    const user = userEvent.setup()
    simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 401, body: { message: 'Non authentifié.', code: 'NON_AUTHENTIFIE' } }
      if (url.endsWith('/etablissement')) {
        return {
          status: 200,
          body: { data: { nom: 'EPO', logo_url: null, comptes_demo: [{ role: 'Laboratoire', email: 'ma.boite+labo@gmail.com' }] } },
        }
      }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/connexion')

    await user.click(await screen.findByText('Comptes de démonstration'))
    await user.click(screen.getByRole('button', { name: /Laboratoire/ }))
    expect(screen.getByLabelText(/Adresse e-mail/)).toHaveValue('ma.boite+labo@gmail.com')
    expect(screen.queryByText(/mot de passe :/i)).not.toBeInTheDocument()
  })

  it('hors mode démo, rien ne s’affiche', async () => {
    simulerApi((url) => {
      if (url.endsWith('/me')) return { status: 401, body: { message: 'Non authentifié.', code: 'NON_AUTHENTIFIE' } }
      if (url.endsWith('/etablissement')) return { status: 200, body: { data: { nom: 'EPO', logo_url: null, comptes_demo: [] } } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/connexion')
    expect(await screen.findByRole('button', { name: /Se connecter/ })).toBeInTheDocument()
    expect(screen.queryByText('Comptes de démonstration')).not.toBeInTheDocument()
  })
})
