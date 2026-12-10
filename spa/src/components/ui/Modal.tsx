import { useEffect, useId, useRef, type ReactNode } from 'react'
import { X } from 'lucide-react'
import { useTranslation } from 'react-i18next'

interface ModalProps {
  open: boolean
  title: string
  onClose: () => void
  children: ReactNode
  footer?: ReactNode
  size?: 'md' | 'lg' | 'xl'
}

const largeurs = {
  md: 'w-[min(32rem,calc(100%-2rem))]',
  lg: 'w-[min(44rem,calc(100%-2rem))]',
  xl: 'w-[min(64rem,calc(100%-2rem))]',
}

/**
 * Fenêtre modale basée sur <dialog> (focus piégé, Échap pour fermer).
 * Le titre n'apparaît que dans la modale elle-même.
 */
export function Modal({ open, title, onClose, children, footer, size = 'md' }: ModalProps) {
  const ref = useRef<HTMLDialogElement>(null)
  const titreId = useId()
  const { t } = useTranslation()

  useEffect(() => {
    const dialog = ref.current
    if (!dialog) return
    if (open && !dialog.open) {
      if (typeof dialog.showModal === 'function') dialog.showModal()
      else dialog.setAttribute('open', '')
    }
    if (!open && dialog.open) {
      if (typeof dialog.close === 'function') dialog.close()
      else dialog.removeAttribute('open')
    }
  }, [open])

  return (
    <dialog
      ref={ref}
      aria-labelledby={titreId}
      onCancel={(e) => {
        e.preventDefault()
        onClose()
      }}
      onClick={(e) => {
        if (e.target === ref.current) onClose()
      }}
      className={`m-auto ${largeurs[size]} max-h-[calc(100dvh-2rem)] rounded-2xl border border-border bg-surface p-0 text-fg shadow-float backdrop:bg-[rgb(16_25_35/45%)] backdrop:backdrop-blur-[2px]`}
    >
      <div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4">
        <h2 id={titreId} className="text-[1.1rem] font-extrabold tracking-[-0.02em]">
          {title}
        </h2>
        <button type="button" onClick={onClose} aria-label={t('fermer')} className="rounded-md p-1 text-fg-muted hover:bg-surface-muted hover:text-fg">
          <X aria-hidden className="size-5" />
        </button>
      </div>
      <div className="max-h-[calc(100dvh-10rem)] overflow-y-auto px-5 py-4">{children}</div>
      {footer ? <div className="flex justify-end gap-2 border-t border-border px-5 py-3">{footer}</div> : null}
    </dialog>
  )
}
