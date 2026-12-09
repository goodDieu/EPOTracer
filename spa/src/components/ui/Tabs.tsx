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
    <div
      role="tablist"
      aria-label={label}
      className="flex w-fit max-w-full gap-1 overflow-x-auto rounded-xl border border-border bg-surface-muted p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
    >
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
            'flex shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-[0.84rem] font-bold transition-colors',
            o.cle === actif ? 'bg-surface text-forest shadow-card' : 'text-fg-muted hover:text-fg',
          )}
        >
          {o.icone}
          {o.libelle}
        </button>
      ))}
    </div>
  )
}
