import type { ReactNode } from 'react'
import { Inbox } from 'lucide-react'
import { cn } from '@/lib/cn'
import { EmptyState } from './EmptyState'
import { Spinner } from './Spinner'
import { DefilementHorizontal } from './DefilementHorizontal'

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
    return <EmptyState icon={vide?.icone ?? <Inbox aria-hidden className="size-7" />} title={vide?.titre ?? 'Aucun élément'} {...(vide?.description ? { description: vide.description } : {})} />
  }

  return (
    <DefilementHorizontal etiquette={legende}>
      <table className="w-full min-w-[40rem] text-left text-[0.86rem]">
        <caption className="sr-only">{legende}</caption>
        <thead className="border-y border-border bg-surface-muted text-[0.7rem] font-extrabold tracking-[0.08em] text-fg-subtle uppercase">
          <tr>
            {colonnes.map((c) => (
              <th key={c.cle} scope="col" className={cn('px-4 py-2.5 font-extrabold', c.className)}>
                {c.titre}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {lignes.map((ligne) => (
            <tr key={cleLigne(ligne)} className="transition-colors hover:bg-surface-muted">
              {colonnes.map((c) => (
                <td key={c.cle} className={cn('px-4 py-3 align-middle text-fg', c.className)}>
                  {c.rendu(ligne)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </DefilementHorizontal>
  )
}
