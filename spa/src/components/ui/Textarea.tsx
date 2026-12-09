import type { TextareaHTMLAttributes } from 'react'
import { cn } from '@/lib/cn'
import { Field } from './Field'
import { describedBy } from './field-utils'

export interface TextareaProps extends TextareaHTMLAttributes<HTMLTextAreaElement> {
  id: string
  label: string
  error?: string | undefined
  hint?: string | undefined
}

export function Textarea({ id, label, error, hint, className, rows = 3, ...props }: TextareaProps) {
  return (
    <Field id={id} label={label} error={error} hint={hint}>
      <textarea
        id={id}
        rows={rows}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy(id, error, hint)}
        className={cn(
          'w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-fg placeholder:text-fg-muted/70 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/25 focus:outline-none aria-invalid:border-red-500',
          className,
        )}
        {...props}
      />
    </Field>
  )
}
