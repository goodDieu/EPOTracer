import { useQuery } from '@tanstack/react-query'
import { PiggyBank } from 'lucide-react'
import { Alert, ChargementPage, ErreurRequete } from '@/components/ui'
import { formatFcfa } from '@/lib/format'
import { achatsApi } from '../api'

/** Budget de l'équipe : alloué, engagé (listes validées), dépensé et restant. */
export function BudgetCarte({ projetId }: { projetId: string }) {
  const budget = useQuery({ queryKey: ['budget', projetId], queryFn: () => achatsApi.budgetProjet(projetId) })
  if (budget.isPending) return <ChargementPage compact label="Chargement du budget…" />
  if (budget.isError) return <ErreurRequete compact erreur={budget.error} onRessayer={() => void budget.refetch()} />
  const b = budget.data
  const indicateurs: [string, string][] = [
    ['Budget alloué', formatFcfa(b.budget)],
    ['Engagé (validé)', formatFcfa(b.engage)],
    ['Dépense réelle', formatFcfa(b.depense_ecole)],
    ['Restant', formatFcfa(b.restant)],
  ]
  return (
    <div className="flex flex-col gap-3">
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {indicateurs.map(([libelle, valeur]) => (
          <div key={libelle} className="rounded-xl border border-border bg-surface-muted px-4 py-3">
            <p className="flex items-center gap-1.5 text-xs font-bold text-fg-subtle">
              <PiggyBank aria-hidden className="size-3.5" />
              {libelle}
            </p>
            <p className="text-lg font-extrabold text-fg">{valeur}</p>
          </div>
        ))}
      </div>
      {b.budget === null ? <Alert tone="info">Le CSAF n'a pas encore fixé le budget de votre équipe : votre liste pourra être soumise, mais pas validée avant.</Alert> : null}
      {b.en_attente > 0 ? <p className="text-xs text-fg-muted">{formatFcfa(b.en_attente)} en attente de décision du CSAF.</p> : null}
      {b.achats_personnels > 0 ? <p className="text-xs text-fg-muted">Achats personnels déclarés : {formatFcfa(b.achats_personnels)} (hors budget de l'école).</p> : null}
      {b.depassement > 0 ? <Alert tone="danger">Dépassement du budget : {formatFcfa(b.depassement)}.</Alert> : null}
    </div>
  )
}
