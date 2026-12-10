import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Crown } from 'lucide-react'
import { Alert, Button, Input, Modal, Select, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { adminApi } from '../api'
import { enOptions } from '../hooks'
import type { Departement } from '../types'

/** Désignation datée d'un enseignant du département comme chef. */
export function DesignerChefModal({ departement, onClose }: { departement: Departement | null; onClose: () => void }) {
  return departement ? <Contenu key={departement.id} departement={departement} onClose={onClose} /> : null
}

function Contenu({ departement, onClose }: { departement: Departement; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [enseignant, setEnseignant] = useState(departement.chef?.id ?? '')
  const [date, setDate] = useState(() => new Date().toISOString().slice(0, 10))

  const enseignants = useQuery({
    queryKey: ['admin', 'personnes', 'ENSEIGNANT', departement.id],
    queryFn: () => adminApi.personnes('ENSEIGNANT', departement.id),
  })

  const designation = useMutation({
    mutationFn: () => adminApi.departements.designerChef(departement.id, enseignant, date),
    onSuccess: (d) => {
      toast.show(`${d.chef?.nom_complet ?? 'Le nouvel enseignant'} est chef du département ${d.nom}.`, 'success')
      void client.invalidateQueries({ queryKey: ['admin'] })
      onClose()
    },
  })

  return (
    <Modal
      open
      title={`Chef du département ${departement.nom}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            disabled={!enseignant}
            loading={designation.isPending}
            icon={<Crown aria-hidden className="size-4" />}
            onClick={() => {
              designation.mutate()
            }}
          >
            Désigner
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {departement.chef ? <Alert tone="info">Chef actuel : {departement.chef.nom_complet}. Sa fonction prendra fin à la date choisie ci-dessous.</Alert> : null}
        {designation.isError ? <Alert tone="danger">{messageErreur(designation.error)}</Alert> : null}
        {enseignants.data?.length === 0 ? <Alert tone="warning">Aucun enseignant actif n'est rattaché à ce département. Créez d'abord son compte depuis « Utilisateurs ».</Alert> : null}
        <Select
          id="chef-enseignant"
          label="Enseignant"
          placeholder="Choisir un enseignant"
          options={enOptions(enseignants.data)}
          value={enseignant}
          onChange={(e) => {
            setEnseignant(e.target.value)
          }}
        />
        <Input
          id="chef-date"
          type="date"
          label="À partir du"
          value={date}
          onChange={(e) => {
            setDate(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}
