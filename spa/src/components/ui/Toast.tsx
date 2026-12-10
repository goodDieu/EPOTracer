import { useCallback, useMemo, useState, type ReactNode } from 'react'
import { CircleAlert, CircleCheck, Info, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/cn'
import { ToastContext, type ToastApi, type ToastTone } from './toast-context'

interface Toast {
  id: number
  message: string
  tone: ToastTone
}

const icones: Record<ToastTone, ReactNode> = {
  success: <CircleCheck aria-hidden className="size-5 text-success" />,
  error: <CircleAlert aria-hidden className="size-5 text-danger" />,
  info: <Info aria-hidden className="size-5 text-info" />,
}

let compteur = 0

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<Toast[]>([])
  const { t } = useTranslation()

  const fermer = useCallback((id: number) => {
    setToasts((liste) => liste.filter((toast) => toast.id !== id))
  }, [])

  const show = useCallback<ToastApi['show']>(
    (message, tone = 'info') => {
      const id = ++compteur
      setToasts((liste) => [...liste, { id, message, tone }])
      window.setTimeout(() => {
        fermer(id)
      }, 5000)
    },
    [fermer],
  )

  const api = useMemo(() => ({ show }), [show])

  return (
    <ToastContext value={api}>
      {children}
      <div aria-live="polite" className="pointer-events-none fixed right-4 bottom-4 z-50 flex w-[min(24rem,calc(100%-2rem))] flex-col gap-2">
        {toasts.map((toast) => (
          <div
            key={toast.id}
            role={toast.tone === 'error' ? 'alert' : 'status'}
            className={cn('apparition pointer-events-auto flex items-start gap-3 rounded-xl border border-border bg-surface p-3 text-[0.86rem] font-medium text-fg shadow-float')}
          >
            {icones[toast.tone]}
            <p className="flex-1">{toast.message}</p>
            <button
              type="button"
              onClick={() => {
                fermer(toast.id)
              }}
              aria-label={t('fermer')}
              className="rounded p-0.5 text-fg-muted hover:text-fg"
            >
              <X aria-hidden className="size-4" />
            </button>
          </div>
        ))}
      </div>
    </ToastContext>
  )
}
