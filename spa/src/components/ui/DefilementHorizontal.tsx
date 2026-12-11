import type { ReactNode } from 'react'
import { MoveHorizontal } from 'lucide-react'
import { cn } from '@/lib/cn'

/**
 * Tableau large : défilement horizontal dans son cadre (jamais la page entière), avec une indication sur mobile.
 * Le cadre est focalisable pour défiler au clavier.
 */
export function DefilementHorizontal({ children, etiquette, className }: { children: ReactNode; etiquette: string; className?: string }) {
  return (
    <div className="flex min-w-0 flex-col gap-1">
      <p aria-hidden className="flex items-center gap-1 text-[0.72rem] font-semibold text-fg-subtle sm:hidden">
        <MoveHorizontal className="size-3.5" /> Faites glisser le tableau pour voir toutes les colonnes.
      </p>
      <div role="region" aria-label={etiquette} tabIndex={0} className={cn('overflow-x-auto focus-visible:ring-2 focus-visible:ring-forest/40 focus-visible:outline-none', className)}>
        {children}
      </div>
    </div>
  )
}
