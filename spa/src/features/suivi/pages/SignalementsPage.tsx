import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Flag } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Button, Card, CardBody, EmptyState, PageHeader, Tabs, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { formatDateHeure } from '@/lib/format'
import { signalementsApi } from '../api'
import { MotifModal } from '../components/MotifModal'
import type { Signalement } from '../types'

/** Signalements sur les projets publiés de la base de connaissances. */
export default function SignalementsPage() {
  const [statut, setStatut] = useState<'OUVERT' | 'TRAITE'>('OUVERT')
  const [cible, setCible] = useState<Signalement | null>(null)
  const toast = useToast()
  const client = useQueryClient()
  const signalements = useQuery({
    queryKey: ['signalements', statut],
    queryFn: () => signalementsApi.lister(statut),
  })
  const traitement = useMutation({
    mutationFn: ({ id, reponse }: { id: string; reponse: string }) => signalementsApi.traiter(id, reponse),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['signalements'] })
      setCible(null)
    },
  })

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Base de connaissances"
        title="Signalements"
        description="Remarques des lecteurs sur les projets publiés (erreur, document manquant…). Répondez pour clore le signalement."
        icon={<Flag aria-hidden className="size-5" />}
      />
      <Tabs<'OUVERT' | 'TRAITE'>
        label="Statut"
        actif={statut}
        onChange={setStatut}
        onglets={[
          { cle: 'OUVERT', libelle: 'Ouverts' },
          { cle: 'TRAITE', libelle: 'Traités' },
        ]}
      />
      {signalements.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : signalements.isError ? (
        <ErreurRequete erreur={signalements.error} onRessayer={() => void signalements.refetch()} />
      ) : !signalements.data.length ? (
        <Card>
          <EmptyState icon={<Flag aria-hidden className="size-6" />} title={statut === 'OUVERT' ? 'Aucun signalement ouvert' : 'Aucun signalement traité'} />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {signalements.data.map((s) => (
                <li key={s.id} className="flex flex-col gap-1.5 py-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <Link to={`/projets/${s.projet.id}`} className="font-bold text-fg hover:text-forest hover:underline">
                      {s.projet.titre}
                    </Link>
                    <Badge tone={s.statut.code === 'OUVERT' ? 'warning' : 'success'}>{s.statut.libelle}</Badge>
                    <span className="text-xs text-fg-subtle">
                      {s.auteur ?? 'Auteur inconnu'} · {formatDateHeure(s.date)}
                    </span>
                    {s.statut.code === 'OUVERT' ? (
                      <Button
                        size="sm"
                        className="ml-auto"
                        icon={<CheckCircle2 aria-hidden className="size-4" />}
                        onClick={() => {
                          setCible(s)
                        }}
                      >
                        Traiter
                      </Button>
                    ) : null}
                  </div>
                  <p className="text-sm whitespace-pre-line text-fg">{s.description}</p>
                  {s.reponse ? <p className="text-[0.84rem] text-fg-muted">Réponse : {s.reponse}</p> : null}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {cible ? (
        <MotifModal
          title="Traiter le signalement"
          label="Réponse transmise à l'auteur"
          confirmLabel="Marquer comme traité"
          danger={false}
          description={`« ${cible.description} »`}
          icon={<CheckCircle2 aria-hidden className="size-4" />}
          loading={traitement.isPending}
          erreur={traitement.error}
          onConfirm={(reponse) => {
            traitement.mutate({ id: cible.id, reponse })
          }}
          onClose={() => {
            setCible(null)
          }}
        />
      ) : null}
    </div>
  )
}
