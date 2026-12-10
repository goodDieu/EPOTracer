import { QueryClient } from '@tanstack/react-query'
import { ApiError } from '@/lib/api'

/** Pas de nouvel essai sur les erreurs 4xx ; deux essais au plus sur les erreurs réseau / 5xx. */
export function creerQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        retry: (echecs, erreur) => !(erreur instanceof ApiError && erreur.status < 500) && echecs < 2,
        refetchOnWindowFocus: false,
      },
      mutations: { retry: false },
    },
  })
}
