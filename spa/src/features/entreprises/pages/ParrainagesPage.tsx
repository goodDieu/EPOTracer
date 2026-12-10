import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Handshake, X } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Button, Card, CardBody, EmptyState, PageHeader, Tabs, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { MotifModal } from '@/features/suivi/components/MotifModal'
import { formatDateHeure } from '@/lib/format'
import { entreprisesApi } from '../api'
import type { DemandeParrainage } from '../types'

/** Chef de département : demandes de parrainage des entreprises sur les projets du département. */
export default function ParrainagesPage() {
  const toast = useToast()
  const client = useQueryClient()
  const [statut, setStatut] = useState<'EN_ATTENTE' | ''>('EN_ATTENTE')
  const [refus, setRefus] = useState<DemandeParrainage | null>(null)
  const demandes = useQuery({ queryKey: ['parrainages', statut], queryFn: () => entreprisesApi.demandes(statut) })
  const decision = useMutation({
    mutationFn: ({ id, accepte, motif }: { id: string; accepte: boolean; motif?: string }) => entreprisesApi.decider(id, accepte ? 'ACCEPTEE' : 'REFUSEE', motif),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['parrainages'] })
      setRefus(null)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Département"
        title="Parrainages"
        description="Une entreprise acceptée devient marraine du projet : vous décidez ensuite quels livrables lui sont ouverts (onglet Documents du projet)."
        icon={<Handshake aria-hidden className="size-5" />}
      />
      <Tabs<'EN_ATTENTE' | ''>
        label="Statut"
        actif={statut}
        onChange={setStatut}
        onglets={[
          { cle: 'EN_ATTENTE', libelle: 'À traiter' },
          { cle: '', libelle: 'Historique' },
        ]}
      />
      {demandes.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : demandes.isError ? (
        <ErreurRequete erreur={demandes.error} onRessayer={() => void demandes.refetch()} />
      ) : !demandes.data.length ? (
        <Card>
          <EmptyState icon={<Handshake aria-hidden className="size-6" />} title={statut ? 'Aucune demande en attente' : 'Aucune demande'} />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {demandes.data.map((d) => (
                <li key={d.id} className="flex flex-wrap items-start gap-3 py-3 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{d.entreprise}</strong> pour{' '}
                    <Link to={`/projets/${d.projet.id}`} className="font-bold text-forest hover:underline">
                      {d.projet.titre}
                    </Link>
                    <span className="block text-xs text-fg-subtle">
                      Équipe {d.projet.equipe} · {d.representant ?? 'Représentant inconnu'} · {formatDateHeure(d.date)}
                    </span>
                    {d.message ? <span className="block text-fg-muted">« {d.message} »</span> : null}
                    {d.motif_refus ? <span className="block text-xs text-fg-subtle">Motif : {d.motif_refus}</span> : null}
                  </span>
                  {d.statut.code === 'EN_ATTENTE' ? (
                    <span className="flex gap-2">
                      <Button
                        size="sm"
                        icon={<Check aria-hidden className="size-4" />}
                        loading={decision.isPending}
                        onClick={() => {
                          decision.mutate({ id: d.id, accepte: true })
                        }}
                      >
                        Accepter
                      </Button>
                      <Button
                        size="sm"
                        variant="secondary"
                        icon={<X aria-hidden className="size-4" />}
                        onClick={() => {
                          setRefus(d)
                        }}
                      >
                        Refuser
                      </Button>
                    </span>
                  ) : (
                    <Badge tone={d.statut.code === 'ACCEPTEE' ? 'success' : 'neutral'}>{d.statut.libelle}</Badge>
                  )}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {refus ? (
        <MotifModal
          title={`Refuser la demande de ${refus.entreprise}`}
          label="Motif du refus"
          confirmLabel="Refuser"
          loading={decision.isPending}
          erreur={decision.error}
          onConfirm={(motif) => {
            decision.mutate({ id: refus.id, accepte: false, motif })
          }}
          onClose={() => {
            setRefus(null)
          }}
        />
      ) : null}
    </div>
  )
}
