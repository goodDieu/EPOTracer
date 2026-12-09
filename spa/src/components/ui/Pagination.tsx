import { ChevronLeft, ChevronRight } from 'lucide-react'
import type { Page } from '@/lib/types'

interface PaginationProps {
  meta: Page<unknown>['meta']
  onPage: (page: number) => void
}

export function Pagination({ meta, onPage }: PaginationProps) {
  if (meta.last_page <= 1) {
    return (
      <p className="px-4 py-3 text-xs text-fg-muted">
        {meta.total} élément{meta.total > 1 ? 's' : ''}
      </p>
    )
  }

  return (
    <nav aria-label="Pagination" className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
      <p className="text-[0.8rem] text-fg-subtle">
        Page {meta.current_page} sur {meta.last_page} · {meta.total} éléments
      </p>
      <div className="flex gap-2">
        <button
          type="button"
          disabled={meta.current_page <= 1}
          onClick={() => {
            onPage(meta.current_page - 1)
          }}
          className="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-surface px-2.5 text-[0.8rem] font-bold text-fg-muted hover:bg-surface-muted disabled:opacity-40"
        >
          <ChevronLeft aria-hidden className="size-4" />
          Précédente
        </button>
        <button
          type="button"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => {
            onPage(meta.current_page + 1)
          }}
          className="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-surface px-2.5 text-[0.8rem] font-bold text-fg-muted hover:bg-surface-muted disabled:opacity-40"
        >
          Suivante
          <ChevronRight aria-hidden className="size-4" />
        </button>
      </div>
    </nav>
  )
}
