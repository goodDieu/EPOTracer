import type { ReactNode } from 'react'
import { ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router'
import { cn } from '@/lib/cn'

interface StatCardProps {
  label: string
  valeur: ReactNode
  detail?: ReactNode
  icone: ReactNode
  lien?: string
  ton?: 'primary' | 'warning' | 'info' | 'danger' | 'violet'
}

const tons = {
  primary: 'bg-forest-soft text-forest',
  warning: 'bg-amber-soft text-warning',
  info: 'bg-blue-soft text-info',
  danger: 'bg-danger-soft text-danger',
  violet: 'bg-violet-soft text-violet',
}

/** Carte d'indicateur (reprise de la v1) : icône teintée, grande valeur, libellé et détail. */
export function StatCard({ label, valeur, detail, icone, lien, ton = 'primary' }: StatCardProps) {
  const contenu = (
    <div
      className={cn(
        'flex h-full min-h-[129px] min-w-0 flex-col rounded-xl border border-border bg-surface px-4 pt-3.5 pb-4 shadow-card transition-[transform,box-shadow] duration-200',
        lien && 'group-hover:-translate-y-0.5 group-hover:shadow-card-hover',
      )}
    >
      <div className="flex items-start justify-between">
        <span className={cn('grid size-9 place-items-center rounded-[9px]', tons[ton])}>{icone}</span>
        {lien ? <ArrowUpRight aria-hidden className="size-4 text-fg-subtle" /> : null}
      </div>
      <p className="mt-auto pt-3 text-[1.45rem] leading-tight font-extrabold tracking-[-0.03em] text-fg">{valeur}</p>
      <p className="mt-1 text-[0.85rem] font-bold text-fg-muted">{label}</p>
      {detail ? <p className="mt-0.5 text-xs text-fg-subtle">{detail}</p> : null}
    </div>
  )

  return lien ? (
    <Link to={lien} className="group block rounded-xl">
      {contenu}
    </Link>
  ) : (
    contenu
  )
}
