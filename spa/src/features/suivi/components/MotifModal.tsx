import { useState, type ReactNode } from 'react'
import { Alert, Button, Modal, Textarea } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'

interface MotifModalProps {
  title: string
  label: string
  confirmLabel: string
  description?: ReactNode
  minimum?: number
  danger?: boolean
  icon?: ReactNode
  loading: boolean
  erreur: unknown
  onConfirm: (motif: string) => void
  onClose: () => void
}

/** Saisie d'un motif (annulation, réponse, avis court) avant une action sensible. */
export function MotifModal({ title, label, confirmLabel, description, minimum = 3, danger = true, icon, loading, erreur, onConfirm, onClose }: MotifModalProps) {
  const [motif, setMotif] = useState('')
  const [tente, setTente] = useState(false)
  const invalide = motif.trim().length < minimum

  return (
    <Modal
      open
      title={title}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={loading}>
            Annuler
          </Button>
          <Button
            variant={danger ? 'danger' : 'primary'}
            loading={loading}
            icon={icon}
            onClick={() => {
              setTente(true)
              if (!invalide) onConfirm(motif.trim())
            }}
          >
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {description ? <div className="text-sm text-fg-muted">{description}</div> : null}
        {erreur ? <Alert tone="danger">{messageErreur(erreur)}</Alert> : null}
        <Textarea
          placeholder="Expliquez en quelques mots"
          id="motif"
          label={label}
          rows={4}
          value={motif}
          onChange={(e) => {
            setMotif(e.target.value)
          }}
          error={tente && invalide ? `Au moins ${minimum} caractères.` : undefined}
        />
      </div>
    </Modal>
  )
}
