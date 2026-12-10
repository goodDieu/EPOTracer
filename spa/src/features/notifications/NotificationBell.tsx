import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useUtilisateur } from '@/features/auth/hooks'
import { Bell, BellRing, Briefcase, CheckCheck, CircleCheck, Crown, UserCheck, UserMinus, UsersRound, type LucideIcon } from 'lucide-react'
import { Link, useNavigate } from 'react-router'
import { cn } from '@/lib/cn'
import { formatDateHeure } from '@/lib/format'
import { notificationsApi, type NotificationApp } from './api'

export const ICONES_NOTIFICATION: Record<string, LucideIcon> = {
  'user-check': UserCheck,
  briefcase: Briefcase,
  'circle-check': CircleCheck,
  bell: Bell,
  'users-round': UsersRound,
  'user-minus': UserMinus,
  crown: Crown,
}

/** Cloche de la barre supérieure : nombre de notifications non lues et aperçu des dernières. */
export function NotificationBell() {
  const client = useQueryClient()
  const navigate = useNavigate()
  const [ouvert, setOuvert] = useState(false)
  const zone = useRef<HTMLDivElement>(null)

  const compteur = useQuery({ queryKey: ['notifications', 'compteur'], queryFn: () => notificationsApi.compteur(), refetchInterval: 60_000 })
  const dernieres = useQuery({ queryKey: ['notifications', 'apercu'], queryFn: () => notificationsApi.lister(1), enabled: ouvert })
  const lire = useMutation({
    mutationFn: (n: NotificationApp) => notificationsApi.marquerLue(n.id),
    onSettled: () => {
      void client.invalidateQueries({ queryKey: ['notifications'] })
    },
  })
  const toutLire = useMutation({
    mutationFn: () => notificationsApi.toutLire(),
    onSettled: () => {
      void client.invalidateQueries({ queryKey: ['notifications'] })
    },
  })

  useEffect(() => {
    if (!ouvert) return
    const fermer = (e: MouseEvent | KeyboardEvent) => {
      if (e instanceof KeyboardEvent ? e.key === 'Escape' : !zone.current?.contains(e.target as Node)) setOuvert(false)
    }
    document.addEventListener('mousedown', fermer)
    document.addEventListener('keydown', fermer)
    return () => {
      document.removeEventListener('mousedown', fermer)
      document.removeEventListener('keydown', fermer)
    }
  }, [ouvert])

  const nonLues = compteur.data ?? 0
  useSignalSonore(nonLues, useUtilisateur().preferences?.son_notifications ?? false)
  const libelle = nonLues ? `Notifications : ${nonLues} non lue${nonLues > 1 ? 's' : ''}` : 'Notifications'

  return (
    <div ref={zone} className="relative">
      <button
        type="button"
        aria-label={libelle}
        title={libelle}
        aria-expanded={ouvert}
        onClick={() => {
          setOuvert(!ouvert)
        }}
        className="relative flex size-9 items-center justify-center rounded-lg text-fg-muted hover:bg-surface-muted hover:text-fg"
      >
        {nonLues ? <BellRing aria-hidden className="size-5" /> : <Bell aria-hidden className="size-5" />}
        {nonLues ? (
          <span className="absolute -top-0.5 -right-0.5 flex min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-semibold text-white">
            {nonLues > 99 ? '99+' : nonLues}
          </span>
        ) : null}
      </button>

      {ouvert ? (
        <div className="absolute right-0 z-40 mt-2 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-border bg-surface shadow-xl">
          <div className="flex items-center justify-between border-b border-border px-4 py-3">
            <p className="text-sm font-semibold text-fg">Notifications</p>
            {nonLues ? (
              <button
                type="button"
                onClick={() => {
                  toutLire.mutate()
                }}
                className="inline-flex items-center gap-1 text-xs font-medium text-forest hover:underline"
              >
                <CheckCheck aria-hidden className="size-3.5" />
                Tout marquer comme lu
              </button>
            ) : null}
          </div>
          <ul className="max-h-96 divide-y divide-border overflow-y-auto">
            {dernieres.data?.data.length === 0 ? <li className="px-4 py-6 text-center text-sm text-fg-muted">Aucune notification.</li> : null}
            {dernieres.data?.data.map((n) => {
              const Icone = ICONES_NOTIFICATION[n.icone] ?? Bell
              return (
                <li key={n.id}>
                  <button
                    type="button"
                    onClick={() => {
                      if (!n.lue) lire.mutate(n)
                      setOuvert(false)
                      if (n.lien) void navigate(n.lien)
                    }}
                    className={cn('flex w-full gap-3 px-4 py-3 text-left hover:bg-surface-muted', !n.lue && 'bg-forest-soft/60')}
                  >
                    <Icone aria-hidden className={cn('mt-0.5 size-5 shrink-0', n.categorie === 'action' ? 'text-warning' : 'text-forest')} />
                    <span className="flex flex-col gap-0.5">
                      <span className="text-sm font-medium text-fg">{n.titre}</span>
                      <span className="text-xs text-fg-muted">{n.message}</span>
                      <span className="text-[11px] text-fg-muted">{formatDateHeure(n.date)}</span>
                    </span>
                  </button>
                </li>
              )
            })}
          </ul>
          <Link
            to="/notifications"
            onClick={() => {
              setOuvert(false)
            }}
            className="block border-t border-border px-4 py-2.5 text-center text-sm font-medium text-forest hover:bg-surface-muted"
          >
            Voir toutes les notifications
          </Link>
        </div>
      ) : null}
    </div>
  )
}

/** Petit signal sonore quand le nombre de notifications non lues augmente (préférence de l'utilisateur). */
function useSignalSonore(nonLues: number, actif: boolean) {
  const precedent = useRef(nonLues)
  useEffect(() => {
    const hausse = nonLues > precedent.current
    precedent.current = nonLues
    if (!actif || !hausse || typeof window.AudioContext !== 'function') return
    try {
      const contexte = new window.AudioContext()
      const oscillateur = contexte.createOscillator()
      const volume = contexte.createGain()
      oscillateur.frequency.value = 880
      volume.gain.setValueAtTime(0.06, contexte.currentTime)
      volume.gain.exponentialRampToValueAtTime(0.0001, contexte.currentTime + 0.35)
      oscillateur.connect(volume).connect(contexte.destination)
      oscillateur.start()
      oscillateur.stop(contexte.currentTime + 0.35)
    } catch {
      // Son bloqué par le navigateur : la cloche suffit.
    }
  }, [nonLues, actif])
}
