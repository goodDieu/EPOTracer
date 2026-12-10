import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Save } from 'lucide-react'
import { Alert, Button, Input, Modal, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { adminApi } from '../api'
import type { Departement } from '../types'

/** Taille maximale des équipes du département, par type de projet. */
export function ReglesModal({ departement, onClose }: { departement: Departement | null; onClose: () => void }) {
  return departement ? <Contenu key={departement.id} departement={departement} onClose={onClose} /> : null
}

function Contenu({ departement, onClose }: { departement: Departement; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [valeurs, setValeurs] = useState(() => Object.fromEntries((departement.regles ?? []).map((r) => [r.type_projet, String(r.taille_equipe_max)])))
  const enregistrement = useMutation({
    mutationFn: () =>
      adminApi.departements.regles(
        departement.id,
        Object.entries(valeurs).map(([type_projet, v]) => ({ type_projet, taille_equipe_max: Number(v) })),
      ),
    onSuccess: () => {
      toast.show('Règles des équipes enregistrées.', 'success')
      void client.invalidateQueries({ queryKey: ['admin'] })
      onClose()
    },
  })

  return (
    <Modal
      open
      title={`Équipes du département ${departement.nom}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={enregistrement.isPending}
            icon={<Save aria-hidden className="size-4" />}
            onClick={() => {
              enregistrement.mutate()
            }}
          >
            Enregistrer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <p className="text-[0.86rem] text-fg-muted">Nombre maximal de membres par équipe, invitations en attente comprises.</p>
        {enregistrement.isError ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
        {(departement.regles ?? []).map((r) => (
          <Input
            placeholder="ex. 4"
            key={r.type_projet}
            id={`taille-${r.type_projet}`}
            type="number"
            min={1}
            max={20}
            label={`${r.libelle} (${r.type_projet})`}
            value={valeurs[r.type_projet] ?? ''}
            onChange={(e) => {
              setValeurs({ ...valeurs, [r.type_projet]: e.target.value })
            }}
          />
        ))}
      </div>
    </Modal>
  )
}
