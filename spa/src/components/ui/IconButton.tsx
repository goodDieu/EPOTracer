import type { ReactNode } from 'react'

interface IconButtonProps {
  label: string
  onClick: () => void
  children: ReactNode
  disabled?: boolean
}

/** Bouton icône : le libellé sert d'info-bulle et de nom accessible. */
export function IconButton({ label, onClick, children, disabled }: IconButtonProps) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={label}
      title={label}
      disabled={disabled}
      className="grid size-[34px] place-items-center rounded-lg border border-transparent text-fg-muted hover:border-border hover:bg-surface-muted hover:text-fg disabled:opacity-40"
    >
      {children}
    </button>
  )
}
