import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'

/** Mutation du stock : toast de succès ou d'erreur, rafraîchissement des listes du laboratoire. */
export function useStockMutation(apres?: () => void) {
  const toast = useToast()
  const client = useQueryClient()
  return useMutation({
    mutationFn: (f: () => Promise<{ message: string }>) => f(),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      for (const cle of ['stock', 'inventaires', 'defauts', 'tableau-de-bord']) void client.invalidateQueries({ queryKey: [cle] })
      apres?.()
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
}
