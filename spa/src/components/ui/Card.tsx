import type { HTMLAttributes, ReactNode } from 'react'
import { cn } from '@/lib/cn'

export function Card({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
  return <div className={cn('min-w-0 rounded-xl border border-border bg-surface shadow-card', className)} {...props} />
}

interface CardHeaderProps {
  title: string
  description?: string
  icon?: ReactNode
  action?: ReactNode
}

export function CardHeader({ title, description, icon, action }: CardHeaderProps) {
  return (
    <div className="flex items-start justify-between gap-3 px-[18px] pt-4 pb-3">
      <div className="flex flex-col gap-1">
        <h2 className="flex items-center gap-2 text-[1.02rem] font-bold tracking-[-0.2px] text-fg">
          {icon}
          {title}
        </h2>
        {description ? <p className="text-[0.82rem] text-fg-subtle">{description}</p> : null}
      </div>
      {action}
    </div>
  )
}

export function CardBody({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
  return <div className={cn('px-[18px] pb-[18px]', className)} {...props} />
}
