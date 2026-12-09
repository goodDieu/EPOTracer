import { useQuery } from '@tanstack/react-query'
import { Download, FileBarChart, Loader } from 'lucide-react'
import { Badge, Button, Card, CardBody, CardHeader, EmptyState, PageHeader, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { rapportsApi } from './api'
import { ExportMenu } from './ExportMenu'

const TON = { EN_ATTENTE: 'info', PRET: 'success', ECHEC: 'danger' } as const

/** Rapports disponibles pour le profil connecté et historique de ses exports. */
export default function RapportsPage() {
  const toast = useToast()
  const types = useQuery({ queryKey: ['rapports', 'types'], queryFn: () => rapportsApi.types() })
  const exports = useQuery({
    queryKey: ['exports'],
    queryFn: () => rapportsApi.exports(),
    refetchInterval: (q) => (q.state.data?.some((e) => e.statut.code === 'EN_ATTENTE') ? 4000 : false),
  })
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Rapports"
        title="Rapports et exports"
        description="Exportez les données de votre périmètre en Excel, PDF (à l'en-tête de l'établissement) ou CSV. Les gros exports sont préparés en arrière-plan : vous êtes prévenu quand ils sont prêts."
        icon={<FileBarChart aria-hidden className="size-5" />}
      />
      {types.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : types.isError ? (
        <ErreurRequete erreur={types.error} onRessayer={() => void types.refetch()} />
      ) : (
        <section aria-label="Rapports disponibles" className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {types.data.map((t) => (
            <Card key={t.code}>
              <CardBody>
                <div className="flex h-full flex-col gap-3">
                  <div>
                    <h2 className="font-extrabold text-fg">{t.libelle}</h2>
                    <p className="text-sm text-fg-muted">{t.description}</p>
                  </div>
                  <div className="mt-auto flex justify-end">
                    <ExportMenu type={t.code} />
                  </div>
                </div>
              </CardBody>
            </Card>
          ))}
        </section>
      )}
      <Card>
        <CardHeader title="Mes exports" description="Les 50 derniers fichiers générés." icon={<Download aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          {!exports.data?.length ? (
            <EmptyState icon={<Download aria-hidden className="size-6" />} title="Aucun export pour l'instant" />
          ) : (
            <ul className="flex flex-col divide-y divide-border">
              {exports.data.map((e) => (
                <li key={e.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{e.type.libelle}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {e.format.toUpperCase()} · demandé le {formatDateHeure(e.date)}
                      {e.lignes !== null ? ` · ${e.lignes} ligne(s)` : ''}
                      {e.erreur ? ` · ${e.erreur}` : ''}
                    </span>
                  </span>
                  <Badge tone={TON[e.statut.code]} icon={e.statut.code === 'EN_ATTENTE' ? <Loader aria-hidden className="size-3.5 animate-spin" /> : undefined}>
                    {e.statut.libelle}
                  </Badge>
                  {e.statut.code === 'PRET' ? (
                    <Button
                      size="sm"
                      variant="secondary"
                      icon={<Download aria-hidden className="size-4" />}
                      onClick={() =>
                        void rapportsApi.telecharger(e).catch((x: unknown) => {
                          toast.show(messageErreur(x), 'error')
                        })
                      }
                    >
                      Télécharger
                    </Button>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
        </CardBody>
      </Card>
    </div>
  )
}
