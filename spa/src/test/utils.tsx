import { render } from '@testing-library/react'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { vi } from 'vitest'
import { Providers } from '@/app/providers'
import { creerQueryClient } from '@/app/queryClient'
import { routes } from '@/app/router'
import type { Utilisateur } from '@/features/auth/types'

export function rendreApplication(chemin = '/') {
  const router = createMemoryRouter(routes, { initialEntries: [chemin] })
  const client = creerQueryClient()
  const rendu = render(
    <Providers client={client}>
      <RouterProvider router={router} />
    </Providers>,
  )
  return { ...rendu, router, client }
}

export function utilisateurDemo(surcharges: Partial<Utilisateur> = {}): Utilisateur {
  return {
    id: '0193f5a2-0000-7000-8000-000000000001',
    nom: 'Sawadogo',
    prenom: 'Aminata',
    nom_complet: 'Aminata Sawadogo',
    email: 'admin@epotracer.local',
    telephone: null,
    type_profil: { code: 'ADMINISTRATEUR', libelle: 'Administrateur' },
    statut: { code: 'ACTIF', libelle: 'Actif' },
    email_verifie: true,
    doit_changer_mot_de_passe: false,
    derniere_connexion: null,
    chef_departement: null,
    ...surcharges,
  }
}

interface Reponse {
  status: number
  body?: unknown
}
type Gestionnaire = (url: string, init: RequestInit) => Reponse

export interface AppelApi {
  url: string
  init: RequestInit
}

/** Corps JSON envoyé lors d'un appel simulé. */
export function corpsJson(appel: AppelApi | undefined): unknown {
  const corps = appel?.init.body
  return typeof corps === 'string' ? (JSON.parse(corps) as unknown) : undefined
}

/** Remplace fetch par un faux serveur ; renvoie la liste des appels pour inspection. */
export function simulerApi(gestionnaire: Gestionnaire): AppelApi[] {
  const appels: AppelApi[] = []
  const espion = vi.fn((entree: RequestInfo | URL, init: RequestInit = {}) => {
    const url = typeof entree === 'string' ? entree : entree instanceof URL ? entree.href : entree.url
    appels.push({ url, init })
    if (url.startsWith('/sanctum/csrf-cookie')) {
      document.cookie = 'XSRF-TOKEN=jeton-csrf%3D; path=/'
      return Promise.resolve(new Response(null, { status: 204 }))
    }
    const { status, body } = gestionnaire(url, init)
    return Promise.resolve(
      new Response(body === undefined ? null : JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
  })
  vi.stubGlobal('fetch', espion)
  return appels
}
