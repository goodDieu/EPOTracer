import { BookOpenCheck, Boxes, PiggyBank, Recycle, Repeat } from 'lucide-react'
import { Card, CardBody, CardHeader, EmptyState, StatCard } from '@/components/ui'
import { formatFcfa, NON_RENSEIGNE } from '@/lib/format'
import type { IndicateursMateriel as Indicateurs } from '../types'

export const AIDE_ECONOMIES =
  "Somme des prix indicatifs des composants remis à un projet alors qu'ils avaient déjà servi à un projet antérieur : autant d'achats que l'école n'a pas eu à refaire."

/** Traçabilité et réemploi : économies, composants suivis, projets documentés, matériel le plus emprunté. */
export function IndicateursMateriel({ m }: { m: Indicateurs }) {
  return (
    <section aria-label="Matériel et réemploi" className="grid grid-cols-1 gap-4 lg:grid-cols-3">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2">
        <StatCard
          label="Économies grâce au réemploi"
          valeur={formatFcfa(m.economies_reemploi)}
          detail={<span title={AIDE_ECONOMIES}>Achats évités en réutilisant le matériel</span>}
          icone={<PiggyBank aria-hidden className="size-5" />}
          ton="primary"
        />
        <StatCard
          label="Taux de réemploi"
          valeur={m.taux_reemploi === null ? NON_RENSEIGNE : `${String(m.taux_reemploi).replace('.', ',')} %`}
          detail="Composants remis qui avaient déjà servi à un projet"
          icone={<Recycle aria-hidden className="size-5" />}
          ton="info"
        />
        <StatCard
          label="Composants suivis"
          valeur={m.suivis}
          detail={`${m.disponibles} disponible${m.disponibles > 1 ? 's' : ''} aujourd'hui, chacun avec son étiquette et son historique`}
          icone={<Boxes aria-hidden className="size-5" />}
          ton="violet"
          lien="/inventaire"
        />
        <StatCard
          label="Projets documentés"
          valeur={m.projets_documentes}
          detail="Publiés dans la base de connaissances"
          icone={<BookOpenCheck aria-hidden className="size-5" />}
          ton="warning"
          lien="/projets-anterieurs"
        />
      </div>
      <Card>
        <CardHeader title="Composants les plus empruntés" icon={<Repeat aria-hidden className="size-4 text-forest" />} />
        <CardBody className="p-0">
          {m.plus_empruntes.length === 0 ? (
            <EmptyState icon={<Repeat aria-hidden className="size-6" />} title="Aucun emprunt pour le moment" />
          ) : (
            <ol className="divide-y divide-border">
              {m.plus_empruntes.map((c, i) => (
                <li key={`${c.designation}-${c.reference ?? ''}`} className="flex items-center gap-3 px-4 py-2.5 text-[0.86rem]">
                  <span className="grid size-6 shrink-0 place-items-center rounded-full bg-forest-soft text-xs font-bold text-forest">{i + 1}</span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-semibold text-fg">{c.designation}</span>
                    {c.reference ? <span className="block text-xs text-fg-muted">{c.reference}</span> : null}
                  </span>
                  <span className="shrink-0 font-bold text-fg">
                    {c.emprunts} emprunt{c.emprunts > 1 ? 's' : ''}
                  </span>
                </li>
              ))}
            </ol>
          )}
        </CardBody>
      </Card>
    </section>
  )
}
