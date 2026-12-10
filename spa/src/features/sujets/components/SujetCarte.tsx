import type { ReactNode } from 'react'
import { BookOpenText, GraduationCap, Tag } from 'lucide-react'
import { Link } from 'react-router'
import { Badge } from '@/components/ui'
import { formatDateCourte } from '@/lib/format'
import { TON_STATUT } from '../statut'
import type { Sujet } from '../types'

/** Carte de sujet : titre, origine, statut, mots clés, encadrement, et actions propres à l'écran. */
export function SujetCarte({ sujet, actions, lien = `/sujets/${sujet.id}` }: { sujet: Sujet; actions?: ReactNode; lien?: string }) {
  return (
    <article
      aria-label={`Sujet ${sujet.titre}`}
      className="apparition flex min-w-0 flex-col gap-3 rounded-xl border border-border bg-surface p-5 shadow-card transition-shadow hover:shadow-card-hover"
    >
      <div className="flex items-start gap-3">
        <span className="grid size-10 shrink-0 place-items-center rounded-[10px] bg-forest-soft text-forest">
          <BookOpenText aria-hidden className="size-5" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <Link to={lien} className="text-[1rem] leading-snug font-extrabold tracking-[-0.01em] text-fg hover:text-forest hover:underline">
            {sujet.titre}
          </Link>
          <p className="text-xs text-fg-subtle">{sujet.origine.libelle}</p>
        </div>
        <Badge tone={TON_STATUT[sujet.statut.code]}>{sujet.statut.libelle}</Badge>
      </div>
      {sujet.fiche.description ? <p className="line-clamp-3 text-[0.86rem] text-fg-muted">{sujet.fiche.description}</p> : null}
      <div className="flex flex-wrap items-center gap-1.5">
        <Badge tone="primary">{sujet.type_projet.code}</Badge>
        {sujet.fiche.niveau_etude ? <Badge tone="info">{sujet.fiche.niveau_etude.libelle}</Badge> : null}
        {sujet.fiche.mots_cles.slice(0, 4).map((m) => (
          <span key={m} className="inline-flex items-center gap-1 rounded-full bg-surface-muted px-2 py-0.5 text-xs text-fg-muted">
            <Tag aria-hidden className="size-3" />
            {m}
          </span>
        ))}
      </div>
      <div className="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-xs text-fg-subtle">
        <span className="flex items-center gap-1.5">
          <GraduationCap aria-hidden className="size-4" />
          {sujet.encadrants.length ? sujet.encadrants.map((e) => `${e.role.libelle} · ${e.nom_complet}`).join(' — ') : 'Encadrant à désigner'}
        </span>
        <span>{sujet.equipe ? `Équipe · ${sujet.equipe.nom}` : `Mis à jour le ${formatDateCourte(sujet.modifie_le)}`}</span>
      </div>
      {actions ? <div className="flex flex-wrap justify-end gap-2">{actions}</div> : null}
    </article>
  )
}
