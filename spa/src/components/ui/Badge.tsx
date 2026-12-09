import type { ReactNode } from 'react'
import { cn } from '@/lib/cn'

type Ton = 'neutral' | 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'violet'

const tons: Record<Ton, string> = {
  neutral: 'bg-neutral-soft text-fg-muted',
  primary: 'bg-forest-soft text-forest',
  success: 'bg-success-soft text-success',
  warning: 'bg-warning-soft text-warning',
  danger: 'bg-danger-soft text-danger',
  info: 'bg-blue-soft text-info',
  violet: 'bg-violet-soft text-violet',
}

interface BadgeProps {
  tone?: Ton
  icon?: ReactNode
  children: ReactNode
  className?: string
}

/** Pastille de statut (style de la v1 : coins légèrement arrondis, texte gras). */
export function Badge({ tone = 'neutral', icon, children, className }: BadgeProps) {
  return (
    <span className={cn('inline-flex max-w-full items-center gap-1 rounded-[5px] px-[7px] py-1 text-xs leading-tight font-extrabold whitespace-nowrap', tons[tone], className)}>
      {icon}
      {children}
    </span>
  )
}
