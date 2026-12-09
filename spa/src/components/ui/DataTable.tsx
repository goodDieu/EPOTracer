import type { ReactNode } from 'react'
import { Inbox } from 'lucide-react'
import { cn } from '@/lib/cn'
import { EmptyState } from './EmptyState'
import { Spinner } from './Spinner'

export interface Colonne<T> {
  cle: string
  titre: string
  rendu: (ligne: T) => ReactNode
  className?: string
}

interface DataTableProps<T> {
  colonnes: Colonne<T>[]
  lignes: T[] | undefined
  cleLigne: (ligne: T) => string
  chargement?: boolean
  vide?: { titre: string; description?: string; icone?: ReactNode }
  legende: string
}

/** Tableau accessible (légende masquée pour les lecteurs d'écran), défilement horizontal sur mobile. */
export function DataTable<T>({ colonnes, lignes, cleLigne, chargement, vide, legende }: DataTableProps<T>) {
  if (chargement && !lignes) {
    return (
      <div className="flex justify-center py-12">
        <Spinner label="Chargement…" />
      </div>
    )
  }

  if (!lignes || lignes.length === 0) {
    return (
      <EmptyState
        icon={vide?.icone ?? <Inbox aria-hidden className="size-7" />}
        title={vide?.titre ?? 'Aucun élément'}
        {...(vide?.description ? { description: vide.description } : {})}
      />
    )
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[40rem] text-left text-sm">
        <caption className="sr-only">{legende}</caption>
        <thead className="border-b border-border bg-surface-muted/60 text-xs tracking-wide text-fg-muted uppercase">
          <tr>
            {colonnes.map((c) => (
              <th key={c.cle} scope="col" className={cn('px-4 py-3 font-medium', c.className)}>
                {c.titre}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {lignes.map((ligne) => (
            <tr key={cleLigne(ligne)} className="hover:bg-surface-muted/50">
              {colonnes.map((c) => (
                <td key={c.cle} className={cn('px-4 py-3 align-middle text-fg', c.className)}>
                  {c.rendu(ligne)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
