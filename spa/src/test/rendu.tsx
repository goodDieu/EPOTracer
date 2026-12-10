import type { ReactElement } from 'react'
import { render } from '@testing-library/react'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { Providers } from '@/app/providers'
import { creerQueryClient } from '@/app/queryClient'

/** Rend un composant isolé avec les fournisseurs (requêtes, notifications, routeur). */
export function rendreComposant(element: ReactElement, chemin = '/') {
  const router = createMemoryRouter([{ path: '*', element }], { initialEntries: [chemin] })
  return render(
    <Providers client={creerQueryClient()}>
      <RouterProvider router={router} />
    </Providers>,
  )
}
