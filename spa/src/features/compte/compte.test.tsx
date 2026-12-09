import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { corpsJson, rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'

const etudiant = utilisateurDemo({ prenom: 'Aïcha', nom: 'Sawadogo', nom_complet: 'Aïcha Sawadogo', type_profil: { code: 'ETUDIANT', libelle: 'Étudiant' } })

describe('Compte', () => {
  it('liste les sessions et ferme celle d’un autre appareil', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: etudiant } }
      if (url.endsWith('/me/sessions') && init.method !== 'DELETE') {
        return {
          status: 200,
          body: {
            data: [
              { id: 'a'.repeat(64), appareil: 'Chrome sur Windows', adresse_ip: '10.0.0.8', derniere_activite: '2026-12-09T10:00:00Z', actuelle: true },
              { id: 'b'.repeat(64), appareil: 'Chrome sur Android', adresse_ip: '10.0.0.9', derniere_activite: '2026-12-08T10:00:00Z', actuelle: false },
            ],
          },
        }
      }
      if (url.includes('/me/sessions/')) return { status: 200, body: { message: 'Session fermée.' } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/securite')
    const ligne = (await screen.findByText('Chrome sur Android')).closest('li') as HTMLElement
    expect(within(ligne).queryByText('Cet appareil')).not.toBeInTheDocument()
    expect(screen.getByText('Cet appareil')).toBeInTheDocument()
    await user.click(within(ligne).getByRole('button', { name: 'Fermer' }))
    await waitFor(() => {
      expect(appels.some((a) => a.url.endsWith(`/me/sessions/${'b'.repeat(64)}`) && a.init.method === 'DELETE')).toBe(true)
    })
  })

  it('enregistre le thème choisi dans les préférences', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: etudiant } }
      if (url.endsWith('/me/preferences') && init.method === 'PUT') return { status: 200, body: { message: 'ok', data: { theme: 'sombre' } } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/preferences')
    await user.click(await screen.findByRole('radio', { name: /Sombre/ }))
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.endsWith('/me/preferences') && a.init.method === 'PUT'))).toEqual({ theme: 'sombre' })
    })
    expect(document.documentElement.classList.contains('dark')).toBe(true)
    await user.click(screen.getByRole('radio', { name: /Clair/ }))
  })
})
