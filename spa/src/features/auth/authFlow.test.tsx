import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'

describe('Parcours d’authentification', () => {
  it('connecte l’utilisateur et affiche son tableau de bord avec son nom complet', async () => {
    const user = userEvent.setup()
    let connecte = false
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/auth/login') && init.method === 'POST') {
        connecte = true
        return { status: 200, body: { data: utilisateurDemo() } }
      }
      if (url.endsWith('/me')) return connecte ? { status: 200, body: { data: utilisateurDemo() } } : { status: 401, body: { code: 'NON_AUTHENTIFIE' } }
      return { status: 404, body: {} }
    })

    const { router } = rendreApplication('/')
    await waitFor(() => {
      expect(router.state.location.pathname).toBe('/connexion')
    })

    await user.type(await screen.findByLabelText('Adresse e-mail'), 'admin@epotracer.local')
    await user.type(screen.getByLabelText('Mot de passe'), 'Demo-EPOTracer-2026!')
    await user.click(screen.getByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByRole('heading', { name: 'Bonjour, Aminata' })).toBeInTheDocument()
    expect(screen.getAllByText('Aminata Sawadogo').length).toBeGreaterThan(0)
    expect(document.body.textContent).not.toContain(utilisateurDemo().id)

    const nav = screen.getByRole('navigation', { name: 'Navigation principale' })
    expect(within(nav).getByRole('link', { name: "Journal d'audit" })).toBeInTheDocument()

    // Le cookie CSRF est récupéré puis renvoyé dans l'en-tête X-XSRF-TOKEN.
    const appelLogin = appels.find(({ url }) => url.endsWith('/auth/login'))
    const entetes = appelLogin?.init.headers as Record<string, string>
    expect(entetes['X-XSRF-TOKEN']).toBe('jeton-csrf=')
    expect(appelLogin?.init.credentials).toBe('include')
  })

  it('explique qu’un compte attend son activation', async () => {
    const user = userEvent.setup()
    simulerApi((url) => {
      if (url.endsWith('/auth/login')) {
        return { status: 403, body: { message: 'En attente', code: 'COMPTE_EN_ATTENTE_ACTIVATION' } }
      }
      return { status: 401, body: { code: 'NON_AUTHENTIFIE' } }
    })
    rendreApplication('/connexion')

    await user.type(await screen.findByLabelText('Adresse e-mail'), 'etudiant@epotracer.local')
    await user.type(screen.getByLabelText('Mot de passe'), 'Demo-EPOTracer-2026!')
    await user.click(screen.getByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByText(/attend son activation par l'administration/)).toBeInTheDocument()
  })

  it('impose le changement de mot de passe avant tout accès', async () => {
    simulerApi((url) => (url.endsWith('/me') ? { status: 200, body: { data: utilisateurDemo({ doit_changer_mot_de_passe: true }) } } : { status: 404, body: {} }))

    const { router } = rendreApplication('/')

    expect(await screen.findByRole('heading', { name: 'Changer votre mot de passe' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/changer-mot-de-passe')
  })

  it('rejoue une fois la requête après un 419 (jeton CSRF expiré)', async () => {
    const user = userEvent.setup()
    let tentatives = 0
    const appels = simulerApi((url) => {
      if (url.endsWith('/auth/forgot-password')) {
        tentatives++
        return tentatives === 1 ? { status: 419, body: { code: 'SESSION_EXPIREE' } } : { status: 200, body: { message: 'ok' } }
      }
      return { status: 401, body: {} }
    })
    rendreApplication('/mot-de-passe-oublie')

    await user.type(await screen.findByLabelText('Adresse e-mail'), 'quelquun@exemple.bf')
    await user.click(screen.getByRole('button', { name: 'Envoyer le lien' }))

    expect(await screen.findByText(/un lien de réinitialisation part dans quelques instants/)).toBeInTheDocument()
    expect(tentatives).toBe(2)
    const appelsCsrf = appels.filter(({ url }) => url.includes('/sanctum/csrf-cookie'))
    expect(appelsCsrf.length).toBeGreaterThanOrEqual(2)
  })
})
