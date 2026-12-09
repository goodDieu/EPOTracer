import type { ReactNode } from 'react'
import { TriangleAlert } from 'lucide-react'
import { Button } from './Button'
import { Modal } from './Modal'

interface ConfirmDialogProps {
  open: boolean
  title: string
  children: ReactNode
  confirmLabel: string
  onConfirm: () => void
  onClose: () => void
  loading?: boolean
  danger?: boolean
  icon?: ReactNode
}

/** Confirmation obligatoire avant toute action destructive ou sensible. */
export function ConfirmDialog({ open, title, children, confirmLabel, onConfirm, onClose, loading, danger = true, icon }: ConfirmDialogProps) {
  return (
    <Modal
      open={open}
      title={title}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={loading}>
            Annuler
          </Button>
          <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm} loading={loading ?? false} icon={icon}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="flex gap-3 text-sm text-fg">
        {danger ? <TriangleAlert aria-hidden className="size-5 shrink-0 text-amber-600" /> : null}
        <div className="flex flex-col gap-2">{children}</div>
      </div>
    </Modal>
  )
}
