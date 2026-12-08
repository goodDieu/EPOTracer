import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { rendreApplication, simulerApi } from '@/test/utils'

describe('Formulaire de connexion', () => {
  it('affiche les erreurs de validation sans appeler l’API de connexion', async () => {
    const user = userEvent.setup()
    const appels = simulerApi(() => ({ status: 401, body: { code: 'NON_AUTHENTIFIE' } }))
    rendreApplication('/connexion')

    await user.click(await screen.findByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByText('Saisissez votre adresse e-mail.')).toBeInTheDocument()
    expect(screen.getByText('Saisissez votre mot de passe.')).toBeInTheDocument()

    await user.type(screen.getByLabelText('Adresse e-mail'), 'pas-une-adresse')
    await user.click(screen.getByRole('button', { name: 'Se connecter' }))
    expect(await screen.findByText('Saisissez une adresse e-mail valide.')).toBeInTheDocument()

    const appelsLogin = appels.filter(({ url }) => url.includes('/auth/login'))
    expect(appelsLogin).toHaveLength(0)
  })

  it('ne montre aucun titre technique (méthode HTTP, identifiant)', async () => {
    simulerApi(() => ({ status: 401, body: {} }))
    rendreApplication('/connexion')

    expect(await screen.findByRole('heading', { name: 'Connexion' })).toBeInTheDocument()
    await waitFor(() => {
      expect(document.body.textContent).not.toMatch(/POST|GET ·|[0-9a-f]{8}-[0-9a-f]{4}-/i)
    })
  })
})
