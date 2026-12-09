import { useQuery } from '@tanstack/react-query'
import { ArrowRight, FileClock, GitCommitVertical } from 'lucide-react'
import { ChargementPage, ErreurRequete } from '@/components/ui'
import { formatDateHeure } from '@/lib/format'
import { sujetsApi } from '../api'

/** Historique d'un sujet : changements d'état et versions de la fiche avec leurs différences. */
export function HistoriqueTimeline({ sujetId }: { sujetId: string }) {
  const historique = useQuery({ queryKey: ['sujets', sujetId, 'historique'], queryFn: () => sujetsApi.historique(sujetId) })
  if (historique.isPending) return <ChargementPage compact label="Chargement de l'historique…" />
  if (historique.isError) return <ErreurRequete compact erreur={historique.error} onRessayer={() => void historique.refetch()} />

  return (
    <ol className="relative flex flex-col gap-4 border-l-2 border-border pl-5">
      {historique.data.map((e, i) => (
        <li key={i} className="relative">
          <span className="absolute top-0.5 -left-[29px] grid size-[18px] place-items-center rounded-full border-2 border-surface bg-forest-soft text-forest">
            {e.type === 'version' ? <FileClock aria-hidden className="size-2.5" /> : <GitCommitVertical aria-hidden className="size-2.5" />}
          </span>
          <p className="text-[0.88rem] font-bold text-fg">{e.titre}</p>
          <p className="text-xs text-fg-subtle">
            {formatDateHeure(e.date)}
            {e.auteur ? ` · ${e.auteur}` : ''}
          </p>
          {e.commentaire ? <p className="mt-1 text-[0.84rem] text-fg-muted">{e.commentaire}</p> : null}
          {e.differences.length ? (
            <dl className="mt-2 flex flex-col gap-1.5 rounded-lg bg-surface-muted p-3 text-[0.82rem]">
              {e.differences.map((d) => (
                <div key={d.champ}>
                  <dt className="font-bold text-fg">{d.champ}</dt>
                  <dd className="flex flex-wrap items-center gap-1.5 text-fg-muted">
                    <span className="line-through decoration-danger/60">{d.avant}</span>
                    <ArrowRight aria-label="devient" className="size-3.5 shrink-0" />
                    <span className="text-fg">{d.apres}</span>
                  </dd>
                </div>
              ))}
            </dl>
          ) : null}
        </li>
      ))}
    </ol>
  )
}
