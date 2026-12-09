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
          'w-full rounded-[10px] border border-border bg-surface px-3 py-2 text-[0.9rem] text-fg placeholder:text-fg-subtle focus:border-forest focus:ring-3 focus:ring-forest/15 focus:outline-none aria-invalid:border-danger',
          className,
        )}
        {...props}
      />
    </Field>
  )
}
