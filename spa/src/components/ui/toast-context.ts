import { createContext, useContext } from 'react'

export type ToastTone = 'success' | 'error' | 'info'

export interface ToastApi {
  show: (message: string, tone?: ToastTone) => void
}

export const ToastContext = createContext<ToastApi | null>(null)

export function useToast(): ToastApi {
  const contexte = useContext(ToastContext)
  if (!contexte) throw new Error('useToast doit être utilisé dans <ToastProvider>.')
  return contexte
}
