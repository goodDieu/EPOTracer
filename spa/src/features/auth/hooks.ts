import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { authApi } from './api'
import type { Utilisateur } from './types'

export const ME_KEY = ['me'] as const

export function useMe() {
  return useQuery({ queryKey: ME_KEY, queryFn: () => authApi.me(), staleTime: 5 * 60_000, retry: false })
}

/** Utilisateur connecté (à n'utiliser que sous <RequireAuth>). */
export function useUtilisateur(): Utilisateur {
  const { data } = useMe()
  if (!data) throw new Error('useUtilisateur doit être utilisé sous <RequireAuth>.')
  return data
}

export function useLogin() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: ({ email, password }: { email: string; password: string }) => authApi.login(email, password),
    onSuccess: (utilisateur) => {
      client.setQueryData(ME_KEY, utilisateur)
    },
  })
}

export function useLogout() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: authApi.logout,
    onSettled: () => {
      client.setQueryData(ME_KEY, null)
      client.removeQueries({ predicate: (q) => q.queryKey[0] !== ME_KEY[0] })
    },
  })
}

export function useChangePassword() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: authApi.changePassword,
    onSuccess: (utilisateur) => {
      client.setQueryData(ME_KEY, utilisateur)
    },
  })
}
