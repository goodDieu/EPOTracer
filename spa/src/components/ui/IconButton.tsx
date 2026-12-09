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
      className="rounded-lg p-2 text-fg-muted hover:bg-surface-muted hover:text-fg disabled:opacity-40"
    >
      {children}
    </button>
  )
}
