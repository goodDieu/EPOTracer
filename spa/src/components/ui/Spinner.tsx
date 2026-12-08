import { LoaderCircle } from 'lucide-react'
import { cn } from '@/lib/cn'

interface SpinnerProps {
  label?: string
  className?: string
}

export function Spinner({ label, className }: SpinnerProps) {
  return (
    <span role="status" className={cn('inline-flex items-center gap-2 text-fg-muted', className)}>
      <LoaderCircle aria-hidden className="size-5 animate-spin" />
      <span className={label ? 'text-sm' : 'sr-only'}>{label ?? 'Chargement…'}</span>
    </span>
  )
}
