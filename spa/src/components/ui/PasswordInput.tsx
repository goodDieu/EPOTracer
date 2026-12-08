import { useState, type InputHTMLAttributes } from 'react'
import { Eye, EyeOff, LockKeyhole } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/cn'
import { Field } from './Field'
import { describedBy } from './field-utils'
import { champClasses } from './Input'

export interface PasswordInputProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> {
  id: string
  label: string
  error?: string | undefined
  hint?: string | undefined
}

/** Champ mot de passe avec bouton accessible pour afficher / masquer la saisie. */
export function PasswordInput({ id, label, error, hint, className, ...props }: PasswordInputProps) {
  const { t } = useTranslation()
  const [visible, setVisible] = useState(false)
  const libelle = visible ? t('motDePasse.masquer') : t('motDePasse.afficher')

  return (
    <Field id={id} label={label} error={error} hint={hint}>
      <div className="relative">
        <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-fg-muted">
          <LockKeyhole aria-hidden className="size-4" />
        </span>
        <input
          id={id}
          type={visible ? 'text' : 'password'}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy(id, error, hint)}
          className={cn(champClasses, 'pr-11 pl-10', className)}
          {...props}
        />
        <button
          type="button"
          onClick={() => {
            setVisible((v) => !v)
          }}
          aria-label={libelle}
          aria-pressed={visible}
          aria-controls={id}
          title={libelle}
          className="absolute inset-y-0 right-1 my-1 flex w-9 items-center justify-center rounded-md text-fg-muted hover:bg-surface-muted hover:text-fg"
        >
          {visible ? <EyeOff aria-hidden className="size-4" /> : <Eye aria-hidden className="size-4" />}
        </button>
      </div>
    </Field>
  )
}
