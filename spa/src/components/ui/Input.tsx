import type { InputHTMLAttributes, ReactNode } from 'react'
import { cn } from '@/lib/cn'
import { Field } from './Field'
import { describedBy } from './field-utils'

export const champClasses =
  'h-10 w-full rounded-[10px] border border-border bg-surface px-3 text-[0.9rem] text-fg placeholder:text-fg-subtle transition-[border-color,box-shadow] focus:border-forest focus:ring-3 focus:ring-forest/15 focus:outline-none aria-invalid:border-danger aria-invalid:bg-danger-soft disabled:opacity-60'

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
