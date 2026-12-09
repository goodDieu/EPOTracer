import type { ReactNode } from 'react'
import { cn } from '@/lib/cn'

export interface Onglet<K extends string> {
  cle: K
  libelle: string
  icone?: ReactNode
}

interface TabsProps<K extends string> {
  onglets: Onglet<K>[]
  actif: K
  onChange: (cle: K) => void
  label: string
}

/** Onglets accessibles (rôle tablist, flèches gauche/droite). */
export function Tabs<K extends string>({ onglets, actif, onChange, label }: TabsProps<K>) {
  return (
    <div role="tablist" aria-label={label} className="flex gap-1 overflow-x-auto border-b border-border [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
      {onglets.map((o, index) => (
        <button
          key={o.cle}
          role="tab"
          type="button"
          id={`onglet-${o.cle}`}
          aria-selected={o.cle === actif}
          tabIndex={o.cle === actif ? 0 : -1}
          onClick={() => {
            onChange(o.cle)
          }}
          onKeyDown={(e) => {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return
            const suivant = onglets[(index + (e.key === 'ArrowRight' ? 1 : onglets.length - 1)) % onglets.length]
            if (suivant) onChange(suivant.cle)
          }}
          className={cn(
            '-mb-px flex shrink-0 items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
            o.cle === actif ? 'border-primary-600 text-primary-700 dark:text-primary-200' : 'border-transparent text-fg-muted hover:text-fg',
          )}
        >
          {o.icone}
          {o.libelle}
        </button>
      ))}
    </div>
  )
}
