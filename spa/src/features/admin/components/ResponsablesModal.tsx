import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { UsersRound } from 'lucide-react'
import { Alert, Button, Modal, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { adminApi } from '../api'
import type { Laboratoire } from '../types'

/** Affectation des responsables d'un laboratoire. */
export function ResponsablesModal({ laboratoire, onClose }: { laboratoire: Laboratoire | null; onClose: () => void }) {
  return laboratoire ? <Contenu key={laboratoire.id} laboratoire={laboratoire} onClose={onClose} /> : null
}

function Contenu({ laboratoire, onClose }: { laboratoire: Laboratoire; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [choisis, setChoisis] = useState<string[]>(() => laboratoire.responsables.map((r) => r.id))

  const personnes = useQuery({
    queryKey: ['admin', 'personnes', 'RESPONSABLE_LABORATOIRE'],
    queryFn: () => adminApi.personnes('RESPONSABLE_LABORATOIRE'),
  })

  const affectation = useMutation({
    mutationFn: () => adminApi.laboratoires.affecterResponsables(laboratoire.id, choisis),
    onSuccess: () => {
      toast.show('Responsables mis à jour.', 'success')
      void client.invalidateQueries({ queryKey: ['admin'] })
      onClose()
    },
  })

  return (
    <Modal
      open
      title={`Responsables · ${laboratoire.nom}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={affectation.isPending}
            icon={<UsersRound aria-hidden className="size-4" />}
            onClick={() => {
              affectation.mutate()
            }}
          >
            Enregistrer
          </Button>
        </>
      }
    >
      <fieldset className="flex flex-col gap-2">
        <legend className="mb-2 text-sm text-fg-muted">Cochez les responsables de ce laboratoire.</legend>
        {affectation.isError ? <Alert tone="danger">{messageErreur(affectation.error)}</Alert> : null}
        {personnes.data?.length === 0 ? <Alert tone="warning">Aucun compte « Responsable de laboratoire » actif. Créez-le depuis « Utilisateurs ».</Alert> : null}
        {(personnes.data ?? []).map((p) => (
          <label key={p.id} className="flex items-center gap-2 text-sm text-fg">
            <input
              type="checkbox"
              className="size-4 accent-[var(--forest)]"
              checked={choisis.includes(p.id)}
              onChange={(e) => {
                setChoisis(e.target.checked ? [...choisis, p.id] : choisis.filter((id) => id !== p.id))
              }}
            />
            {p.libelle}
          </label>
        ))}
      </fieldset>
    </Modal>
  )
}
