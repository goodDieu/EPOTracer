import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Laptop, LogOut, MonitorSmartphone, ShieldCheck, Smartphone } from 'lucide-react'
import { Badge, Button, Card, CardBody, CardHeader, ChargementPage, ErreurRequete, PageHeader, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { ChangerMotDePasse } from '@/features/profil/ProfilPage'
import { formatDateHeure } from '@/lib/format'
import { compteApi } from './api'

/** Sécurité et sessions : mot de passe et appareils connectés (fermeture à distance). */
export default function SecuritePage() {
  const toast = useToast()
  const client = useQueryClient()
  const sessions = useQuery({ queryKey: ['me', 'sessions'], queryFn: () => compteApi.sessions() })
  const fermeture = useMutation({
    mutationFn: (id: string | null) => (id ? compteApi.fermerSession(id) : compteApi.fermerAutres()),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['me', 'sessions'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const autres = (sessions.data ?? []).filter((s) => !s.actuelle).length

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <PageHeader
        eyebrow="Compte"
        title="Sécurité et sessions"
        description="Changez votre mot de passe et fermez les sessions ouvertes sur des appareils que vous n'utilisez plus."
        icon={<ShieldCheck aria-hidden className="size-5" />}
      />
      <ChangerMotDePasse />
      <Card>
        <CardHeader
          title="Sessions ouvertes"
          description="Une session inconnue ? Fermez-la puis changez votre mot de passe."
          icon={<MonitorSmartphone aria-hidden className="size-4 text-forest" />}
          action={
            autres > 0 ? (
              <Button
                size="sm"
                variant="secondary"
                icon={<LogOut aria-hidden className="size-4" />}
                loading={fermeture.isPending && fermeture.variables === null}
                onClick={() => {
                  fermeture.mutate(null)
                }}
              >
                Fermer les autres sessions
              </Button>
            ) : undefined
          }
        />
        <CardBody>
          {sessions.isPending ? (
            <ChargementPage compact label="Chargement des sessions…" />
          ) : sessions.isError ? (
            <ErreurRequete compact erreur={sessions.error} onRessayer={() => void sessions.refetch()} />
          ) : (
            <ul className="flex flex-col divide-y divide-border">
              {sessions.data.map((s) => (
                <li key={s.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                  {/Android|iOS/.test(s.appareil) ? <Smartphone aria-hidden className="size-5 text-fg-muted" /> : <Laptop aria-hidden className="size-5 text-fg-muted" />}
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{s.appareil}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {s.adresse_ip ?? 'Adresse inconnue'} · dernière activité le {formatDateHeure(s.derniere_activite)}
                    </span>
                  </span>
                  {s.actuelle ? (
                    <Badge tone="success">Cet appareil</Badge>
                  ) : (
                    <Button
                      size="sm"
                      variant="ghost"
                      icon={<LogOut aria-hidden className="size-4" />}
                      loading={fermeture.isPending && fermeture.variables === s.id}
                      onClick={() => {
                        fermeture.mutate(s.id)
                      }}
                    >
                      Fermer
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}
        </CardBody>
      </Card>
    </div>
  )
}
