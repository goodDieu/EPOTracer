import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router/dom'
import '@/app/i18n'
import { Providers } from '@/app/providers'
import { creerRouter } from '@/app/router'
import './index.css'

const racine = document.getElementById('root')
if (!racine) throw new Error('Élément #root introuvable.')

createRoot(racine).render(
  <StrictMode>
    <Providers>
      <RouterProvider router={creerRouter()} />
    </Providers>
  </StrictMode>,
)
