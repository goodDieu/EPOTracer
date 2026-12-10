import type { ReactNode } from 'react'
import { CircleAlert } from 'lucide-react'

interface FieldProps {
  id: string
  label: string
  error?: string | undefined
  hint?: string | undefined
  children: ReactNode
}

/** Libellé, aide et message d'erreur reliés au champ (aria-describedby). */
export function Field({ id, label, error, hint, children }: FieldProps) {
  return (
    <div className="flex flex-col gap-2">
      <label htmlFor={id} className="text-[0.86rem] font-bold text-info">
        {label}
      </label>
      {children}
      {hint && !error ? (
        <p id={`${id}-aide`} className="text-xs text-fg-subtle">
          {hint}
        </p>
      ) : null}
      {error ? (
        <p id={`${id}-erreur`} role="alert" className="flex items-center gap-1 text-xs font-semibold text-danger">
          <CircleAlert aria-hidden className="size-3.5 shrink-0" />
          {error}
        </p>
      ) : null}
    </div>
  )
}
