import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CheckCheck } from 'lucide-react'
import { useNavigate } from 'react-router'
import { Button, Card, EmptyState, PageHeader, Pagination, Spinner } from '@/components/ui'
import { cn } from '@/lib/cn'
import { formatDateHeure } from '@/lib/format'
import { notificationsApi } from './api'
import { ICONES_NOTIFICATION } from './NotificationBell'

export function NotificationsPage() {
  const client = useQueryClient()
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [nonLues, setNonLues] = useState(false)
  const liste = useQuery({ queryKey: ['notifications', 'liste', page, nonLues], queryFn: () => notificationsApi.lister(page, nonLues), placeholderData: keepPreviousData })
  const invalider = () => void client.invalidateQueries({ queryKey: ['notifications'] })
  const lire = useMutation({ mutationFn: (id: string) => notificationsApi.marquerLue(id), onSettled: invalider })
  const toutLire = useMutation({ mutationFn: () => notificationsApi.toutLire(), onSettled: invalider })

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6">
      <PageHeader
        title="Notifications"
        icon={<Bell aria-hidden className="size-5" />}
        actions={
          <Button
            variant="secondary"
            icon={<CheckCheck aria-hidden className="size-4" />}
            loading={toutLire.isPending}
            onClick={() => {
              toutLire.mutate()
            }}
          >
            Tout marquer comme lu
          </Button>
        }
      />
      <label className="flex items-center gap-2 text-sm text-fg">
        <input
          type="checkbox"
          className="size-4 accent-[var(--forest)]"
          checked={nonLues}
          onChange={(e) => {
            setNonLues(e.target.checked)
            setPage(1)
          }}
        />
        Seulement les non lues
      </label>
      <Card>
        {liste.isPending ? (
          <div className="flex justify-center py-10">
            <Spinner label="Chargement…" />
          </div>
        ) : !liste.data?.data.length ? (
          <EmptyState icon={<Bell aria-hidden className="size-7" />} title="Aucune notification" />
        ) : (
          <ul className="divide-y divide-border">
            {liste.data.data.map((n) => {
              const Icone = ICONES_NOTIFICATION[n.icone] ?? Bell
              return (
                <li key={n.id} className={cn('flex gap-3 px-4 py-4', !n.lue && 'bg-forest-soft/60')}>
                  <Icone aria-hidden className={cn('mt-0.5 size-5 shrink-0', n.categorie === 'action' ? 'text-warning' : 'text-forest')} />
                  <div className="flex flex-1 flex-col gap-1">
                    <p className="text-sm font-medium text-fg">{n.titre}</p>
                    <p className="text-sm text-fg-muted">{n.message}</p>
                    <div className="flex flex-wrap items-center gap-3 text-xs text-fg-muted">
                      <time dateTime={n.date}>{formatDateHeure(n.date)}</time>
                      {n.lien ? (
                        <button
                          type="button"
                          className="font-medium text-forest hover:underline"
                          onClick={() => {
                            if (!n.lue) lire.mutate(n.id)
                            if (n.lien) void navigate(n.lien)
                          }}
                        >
                          Ouvrir
                        </button>
                      ) : null}
                      {!n.lue ? (
                        <button
                          type="button"
                          className="font-medium hover:underline"
                          onClick={() => {
                            lire.mutate(n.id)
                          }}
                        >
                          Marquer comme lue
                        </button>
                      ) : null}
                    </div>
                  </div>
                </li>
              )
            })}
          </ul>
        )}
        {liste.data ? <Pagination meta={liste.data.meta} onPage={setPage} /> : null}
      </Card>
    </div>
  )
}
