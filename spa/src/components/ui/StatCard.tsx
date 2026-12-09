import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { cn } from '@/lib/cn'
import { Card } from './Card'

interface StatCardProps {
  label: string
  valeur: ReactNode
  detail?: ReactNode
  icone: ReactNode
  lien?: string
  ton?: 'primary' | 'warning' | 'info' | 'danger'
}

const tons = {
  primary: 'bg-primary-50 text-primary-700 dark:bg-primary-800/30 dark:text-primary-200',
  warning: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
  info: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300',
  danger: 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300',
}

export function StatCard({ label, valeur, detail, icone, lien, ton = 'primary' }: StatCardProps) {
  const contenu = (
    <Card className={cn('flex h-full items-start gap-4 p-5', lien && 'transition-shadow hover:shadow-md')}>
      <span className={cn('flex size-11 shrink-0 items-center justify-center rounded-xl', tons[ton])}>{icone}</span>
      <div className="flex min-w-0 flex-col gap-1">
        <p className="text-sm font-medium text-fg-muted">{label}</p>
        <p className="text-2xl font-semibold text-fg">{valeur}</p>
        {detail ? <p className="text-xs text-fg-muted">{detail}</p> : null}
      </div>
    </Card>
  )

  return lien ? (
    <Link to={lien} className="block rounded-xl">
      {contenu}
    </Link>
  ) : (
    contenu
  )
}
