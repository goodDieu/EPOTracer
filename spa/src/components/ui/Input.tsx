import type { InputHTMLAttributes, ReactNode } from 'react'
import { cn } from '@/lib/cn'
import { Field } from './Field'
import { describedBy } from './field-utils'

export const champClasses =
  'h-10 w-full rounded-lg border border-border bg-surface px-3 text-sm text-fg placeholder:text-fg-muted/70 transition-colors focus:border-primary-600 focus:outline-none focus:ring-2 focus:ring-primary-600/25 aria-invalid:border-red-500 disabled:opacity-60'

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {
  id: string
  label: string
  error?: string | undefined
  hint?: string | undefined
  icon?: ReactNode
}

export function Input({ id, label, error, hint, icon, className, ...props }: InputProps) {
  return (
    <Field id={id} label={label} error={error} hint={hint}>
      <div className="relative">
        {icon ? <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-fg-muted">{icon}</span> : null}
        <input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy(id, error, hint)}
          className={cn(champClasses, icon ? 'pl-10' : undefined, className)}
          {...props}
        />
      </div>
    </Field>
  )
}
