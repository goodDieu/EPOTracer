import type { ReactNode } from 'react'
import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react'
import { cn } from '@/lib/cn'

type Ton = 'info' | 'success' | 'warning' | 'danger'

const styles: Record<Ton, { classes: string; icone: ReactNode }> = {
  info: { classes: 'border-info/20 bg-blue-soft text-info', icone: <Info aria-hidden className="size-5 shrink-0" /> },
  success: { classes: 'border-success/20 bg-success-soft text-success', icone: <CircleCheck aria-hidden className="size-5 shrink-0" /> },
  warning: { classes: 'border-warning/20 bg-warning-soft text-warning', icone: <TriangleAlert aria-hidden className="size-5 shrink-0" /> },
  danger: { classes: 'border-danger/20 bg-danger-soft text-danger', icone: <CircleAlert aria-hidden className="size-5 shrink-0" /> },
}

interface AlertProps {
  tone?: Ton
  title?: string
  children: ReactNode
}

export function Alert({ tone = 'info', title, children }: AlertProps) {
  const { classes, icone } = styles[tone]

  return (
    <div role={tone === 'danger' || tone === 'warning' ? 'alert' : 'status'} className={cn('flex gap-3 rounded-[10px] border p-3 text-[0.84rem] font-medium', classes)}>
      {icone}
      <div className="flex flex-col gap-0.5">
        {title ? <p className="font-extrabold">{title}</p> : null}
        <div>{children}</div>
      </div>
    </div>
  )
}
