import type { ButtonHTMLAttributes, ReactNode } from 'react'
import { LoaderCircle } from 'lucide-react'
import { cn } from '@/lib/cn'

type Variante = 'primary' | 'secondary' | 'ghost' | 'danger'
type Taille = 'sm' | 'md' | 'lg'

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variante
  size?: Taille
  loading?: boolean
  icon?: ReactNode
}

const variantes: Record<Variante, string> = {
  primary: 'border-forest bg-forest text-on-primary shadow-[0_2px_4px_rgb(15_80_66/12%)] hover:border-forest-deep hover:bg-forest-deep',
  secondary: 'border-border bg-surface text-fg-muted hover:border-border-strong hover:bg-surface-muted hover:text-fg',
  ghost: 'border-transparent text-fg-muted hover:bg-surface-muted hover:text-fg',
  danger: 'border-danger bg-danger text-white hover:brightness-95 dark:text-paper',
}

const tailles: Record<Taille, string> = {
  sm: 'min-h-[34px] px-2.5 text-[0.82rem] gap-1.5',
  md: 'min-h-10 px-3.5 text-[0.9rem] gap-2',
  lg: 'min-h-12 px-5 text-[0.95rem] gap-2',
}

export function Button({ variant = 'primary', size = 'md', loading = false, icon, className, children, disabled, type = 'button', ...props }: ButtonProps) {
  return (
    <button
      type={type}
      disabled={disabled ?? loading}
      aria-busy={loading || undefined}
      className={cn(
        'inline-flex items-center justify-center rounded-lg border font-bold transition-[background,border-color,color] duration-150 disabled:cursor-not-allowed disabled:opacity-60',
        variantes[variant],
        tailles[size],
        className,
      )}
      {...props}
    >
      {loading ? <LoaderCircle aria-hidden className="size-4 animate-spin" /> : icon}
      {children}
    </button>
  )
}
