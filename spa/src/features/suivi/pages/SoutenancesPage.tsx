import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Presentation } from 'lucide-react'
import { Button, Card, EmptyState, PageHeader, Pagination, ChargementPage, ErreurRequete } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { projetsApi } from '@/features/sujets/api'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { soutenancesApi } from '../api'
import { PlanifierSoutenanceModal, SoutenanceCarte } from '../components/Soutenances'
import { ExportMenu } from '@/features/rapports/ExportMenu'

/** Calendrier des soutenances : le chef de département planifie, annule et saisit les résultats. */
export default function SoutenancesPage() {
  const moi = useUtilisateur()
  const chef = moi.chef_departement !== null
  const { page, changer } = useFiltresUrl([] as const)
  const [planifier, setPlanifier] = useState(false)
  const soutenances = useQuery({
    queryKey: ['soutenances', page],
    queryFn: () => soutenancesApi.lister({ page }),
    placeholderData: keepPreviousData,
  })
  const projets = useQuery({
    queryKey: ['projets', 'departement', 'a-soutenir'],
    queryFn: () => projetsApi.lister({ portee: 'departement', par_page: 100 }),
    enabled: chef,
  })
  const planifies = new Set((soutenances.data?.data ?? []).filter((s) => s.statut.code !== 'ANNULEE').map((s) => s.projet.id))
  const aSoutenir = (projets.data?.data ?? [])
    .filter((p) => !['SOUTENU', 'CLOTURE', 'ABANDONNE'].includes(p.statut.code) && !planifies.has(p.id))
    .map((p) => ({ id: p.id, libelle: `${p.titre} (${p.equipe.nom})` }))
  const liste = soutenances.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Suivi de projet"
        title="Soutenances"
        description={
          chef
            ? 'Planifiez les soutenances du département avec leur jury, annulez-les avec un motif et saisissez les résultats.'
            : 'Les soutenances qui vous concernent, avec leur jury et leur résultat.'
        }
        icon={<Presentation aria-hidden className="size-5" />}
        actions={
          <>
            <ExportMenu type="soutenances" />
            {chef && aSoutenir.length ? (
              <Button
                icon={<Presentation aria-hidden className="size-4" />}
                onClick={() => {
                  setPlanifier(true)
                }}
              >
                Planifier une soutenance
              </Button>
            ) : undefined}
          </>
        }
      />
      {soutenances.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : soutenances.isError ? (
        <ErreurRequete erreur={soutenances.error} onRessayer={() => void soutenances.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<Presentation aria-hidden className="size-6" />} title="Aucune soutenance planifiée" />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
          {liste.map((s) => (
            <SoutenanceCarte key={s.id} soutenance={s} gerer={chef} />
          ))}
        </div>
      )}
      {soutenances.data && soutenances.data.meta.last_page > 1 ? (
        <Pagination
          meta={soutenances.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
      {planifier ? (
        <PlanifierSoutenanceModal
          projets={aSoutenir}
          onClose={() => {
            setPlanifier(false)
          }}
        />
      ) : null}
    </div>
  )
}
