import { useEffect, useState, type ReactNode } from 'react'
import { QueryClientProvider, type QueryClient } from '@tanstack/react-query'
import { ToastProvider } from '@/components/ui'
import { ME_KEY } from '@/features/auth/hooks'
import { onUnauthenticated } from '@/lib/api'
import { creerQueryClient } from './queryClient'

export function Providers({ children, client }: { children: ReactNode; client?: QueryClient }) {
  const [queryClient] = useState(() => client ?? creerQueryClient())

  useEffect(() => {
    // Session expirée côté serveur : l'utilisateur est renvoyé vers la connexion.
    onUnauthenticated(() => {
      queryClient.setQueryData(ME_KEY, null)
    })
    return () => {
      onUnauthenticated(null)
    }
  }, [queryClient])

  return (
    <QueryClientProvider client={queryClient}>
      <ToastProvider>{children}</ToastProvider>
    </QueryClientProvider>
  )
}
