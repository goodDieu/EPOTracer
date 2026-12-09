import type { ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ShieldCheck } from 'lucide-react'
import { api } from '@/lib/api'
import { cn } from '@/lib/cn'
import { ThemeToggle } from './ThemeToggle'

interface AuthLayoutProps {
  title: string
  subtitle?: string
  icon?: ReactNode
  children: ReactNode
  /** Formulaire long (inscriptions) : une seule colonne plus large, sans photo. */
  large?: boolean
}

interface EtablissementPublic {
  nom: string
  logo_url: string | null
}

/**
 * Pages d'accès : carte en deux colonnes, formulaire à gauche et photo du campus à droite.
 */
export function AuthLayout({ title, subtitle, icon, children, large = false }: AuthLayoutProps) {
  const etablissement = useQuery({
    queryKey: ['etablissement', 'public'],
    queryFn: async () => (await api.get<{ data: EtablissementPublic }>('/etablissement')).data,
    staleTime: 10 * 60_000,
    retry: false,
  })

  return (
    <div className="relative grid min-h-screen place-items-center overflow-hidden bg-blue-soft p-0 sm:p-6 dark:bg-paper">
      <div
        className={cn(
          'apparition z-10 grid min-h-screen w-full overflow-hidden border-border bg-surface shadow-[0_35px_100px_rgb(26_53_57/12%)] sm:min-h-0 sm:rounded-[26px] sm:border',
          large ? 'max-w-[780px]' : 'max-w-[1120px] lg:min-h-[min(680px,calc(100vh-48px))] lg:grid-cols-[1.08fr_0.92fr]',
        )}
      >
        <div className="relative grid place-items-center px-5 py-10 sm:px-10 lg:px-12">
          <div className="absolute top-5 right-5">
            <ThemeToggle />
          </div>
          <main className={cn('zone-acces w-full', large ? 'max-w-[620px]' : 'max-w-[380px]')}>
            <div className="mb-5 inline-flex items-center gap-3 rounded-2xl border border-border bg-forest-soft px-3 py-2.5 shadow-[0_10px_28px_rgb(17_42_31/4%)]">
              <img
                src={etablissement.data?.logo_url ?? '/logo_epo.jpeg'}
                alt={`Logo de ${etablissement.data?.nom ?? "l'EPO"}`}
                className="size-11 rounded-xl bg-white object-cover"
              />
              <span className="flex flex-col">
                <strong className="text-base font-extrabold text-forest-deep">EPOTracer</strong>
                <small className="text-xs text-fg-muted">{etablissement.data?.nom ?? 'Atelier des projets'}</small>
              </span>
            </div>
            <h1 className="flex items-center gap-2 text-[clamp(1.9rem,3vw,2.5rem)] leading-tight font-bold tracking-[-0.045em] text-info">
              {icon}
              {title}
            </h1>
            {subtitle ? <p className="mt-2 mb-7 text-[0.95rem] text-fg-muted">{subtitle}</p> : <div className="mb-7" />}
            {children}
            <p className="mt-9 flex items-center justify-center gap-1.5 text-xs text-fg-muted">
              <ShieldCheck aria-hidden className="size-4 text-forest" />
              Connexion sécurisée · vos données restent dans l'établissement
            </p>
          </main>
        </div>
        {large ? null : (
          <div
            aria-hidden
            className="hidden min-h-full bg-forest-soft bg-cover bg-center lg:block"
            style={{ backgroundImage: 'url(/campus-epo.jpeg)' }}
          />
        )}
      </div>
    </div>
  )
}
