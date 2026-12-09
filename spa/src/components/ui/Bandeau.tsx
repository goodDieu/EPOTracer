import type { ReactNode } from 'react'
import { ChevronRight } from 'lucide-react'
import { Link } from 'react-router'
import { cn } from '@/lib/cn'

type Ton = 'warning' | 'danger' | 'info'

/** Couleurs de jetons (clair et sombre) : le survol renforce la bordure et souligne, sans jamais masquer le texte. */
const tons: Record<Ton, string> = {
  warning: 'border-warning/30 bg-warning-soft text-warning hover:border-warning',
  danger: 'border-danger/30 bg-danger-soft text-danger hover:border-danger',
  info: 'border-info/30 bg-blue-soft text-info hover:border-info',
}

/** Bandeau d'avertissement cliquable (lien ou bouton). */
export function Bandeau({ ton, icone, children, to, onClick }: { ton: Ton; icone: ReactNode; children: ReactNode; to?: string; onClick?: () => void }) {
  const classes = cn('group flex w-full items-center gap-3 rounded-xl border px-4 py-3 text-left text-sm font-semibold transition-colors', tons[ton])
  const contenu = (
    <>
      <span className="shrink-0">{icone}</span>
      <span className="min-w-0 flex-1 group-hover:underline">{children}</span>
      <ChevronRight aria-hidden className="size-4 shrink-0 transition-transform group-hover:translate-x-0.5" />
    </>
  )
  return to ? (
    <Link to={to} className={classes}>
      {contenu}
    </Link>
  ) : (
    <button type="button" onClick={onClick} className={classes}>
      {contenu}
    </button>
  )
}
