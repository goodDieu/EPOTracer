import type { ReactNode } from 'react'
import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react'
import { cn } from '@/lib/cn'

type Ton = 'info' | 'success' | 'warning' | 'danger'

const styles: Record<Ton, { classes: string; icone: ReactNode }> = {
  info: { classes: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/50 dark:text-sky-200', icone: <Info aria-hidden className="size-5 shrink-0" /> },
  success: { classes: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200', icone: <CircleCheck aria-hidden className="size-5 shrink-0" /> },
  warning: { classes: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200', icone: <TriangleAlert aria-hidden className="size-5 shrink-0" /> },
  danger: { classes: 'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200', icone: <CircleAlert aria-hidden className="size-5 shrink-0" /> },
}

interface AlertProps {
  tone?: Ton
  title?: string
  children: ReactNode
}

export function Alert({ tone = 'info', title, children }: AlertProps) {
  const { classes, icone } = styles[tone]

  return (
    <div role={tone === 'danger' || tone === 'warning' ? 'alert' : 'status'} className={cn('flex gap-3 rounded-lg border p-3 text-sm', classes)}>
      {icone}
      <div className="flex flex-col gap-0.5">
        {title ? <p className="font-semibold">{title}</p> : null}
        <div>{children}</div>
      </div>
    </div>
  )
}
