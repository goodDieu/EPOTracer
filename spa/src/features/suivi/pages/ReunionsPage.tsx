import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { CalendarClock, CalendarPlus, History } from 'lucide-react'
import { Button, Card, EmptyState, PageHeader, Pagination, Tabs, ChargementPage, ErreurRequete } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { projetsApi } from '@/features/sujets/api'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { rencontresApi } from '../api'
import { PlanifierRencontreModal } from '../components/RencontreModals'
import { RencontreCarte } from '../components/RencontreCarte'
import { ExportMenu } from '@/features/rapports/ExportMenu'

type Periode = 'a_venir' | 'passees'

/** Réunions de suivi : l'étudiant les demande à son encadrant, l'enseignant planifie, reporte et clôture. */
export default function ReunionsPage() {
  const moi = useUtilisateur()
  const vueEnseignant = moi.type_profil.code === 'ENSEIGNANT'
  const { page, changer, filtres } = useFiltresUrl(['periode'] as const)
  const periode: Periode = filtres.periode === 'passees' ? 'passees' : 'a_venir'
  const [planifier, setPlanifier] = useState(false)

  const rencontres = useQuery({
    queryKey: ['rencontres', periode, page],
    queryFn: () => rencontresApi.lister({ periode, page }),
    placeholderData: keepPreviousData,
  })
  const projets = useQuery({
    queryKey: ['projets', 'pour-rencontre'],
    queryFn: () => projetsApi.lister({ par_page: 100 }),
  })
  const options = (projets.data?.data ?? [])
    .filter((p) => !['SOUTENU', 'CLOTURE', 'ABANDONNE'].includes(p.statut.code))
    .map((p) => ({
      id: p.id,
      libelle: vueEnseignant ? `${p.titre} (${p.equipe.nom})` : p.titre,
    }))
  const liste = rencontres.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Suivi de projet"
        title="Réunions et comptes rendus"
        description={
          vueEnseignant
            ? 'Les rencontres avec les équipes que vous encadrez : planifiez, reportez, clôturez avec les présences, puis examinez les comptes rendus.'
            : "Vos rencontres avec l'encadrant. Après chaque rencontre, l'équipe rédige le compte rendu et le soumet pour approbation."
        }
        icon={<CalendarClock aria-hidden className="size-5" />}
        actions={
          <>
            <ExportMenu type="rencontres" />
            {options.length ? (
              <Button
                icon={<CalendarPlus aria-hidden className="size-4" />}
                onClick={() => {
                  setPlanifier(true)
                }}
              >
                Planifier une rencontre
              </Button>
            ) : undefined}
          </>
        }
      />
      <Tabs<Periode>
        label="Période"
        actif={periode}
        onChange={(p) => {
          changer('periode', p === 'a_venir' ? '' : p)
        }}
        onglets={[
          {
            cle: 'a_venir',
            libelle: 'À venir',
            icone: <CalendarClock aria-hidden className="size-4" />,
          },
          {
            cle: 'passees',
            libelle: 'Passées et comptes rendus',
            icone: <History aria-hidden className="size-4" />,
          },
        ]}
      />
      {rencontres.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : rencontres.isError ? (
        <ErreurRequete erreur={rencontres.error} onRessayer={() => void rencontres.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState
            icon={<CalendarClock aria-hidden className="size-6" />}
            title={periode === 'a_venir' ? 'Aucune rencontre prévue' : 'Aucune rencontre passée'}
            description={options.length ? 'Planifiez une rencontre pour faire le point sur l’avancement.' : 'Les rencontres sont possibles dès qu’un projet est attribué avec un encadrant.'}
          />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
          {liste.map((r) => (
            <RencontreCarte key={r.id} rencontre={r} vueEnseignant={vueEnseignant} />
          ))}
        </div>
      )}
      {rencontres.data && rencontres.data.meta.last_page > 1 ? (
        <Pagination
          meta={rencontres.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
      {planifier ? (
        <PlanifierRencontreModal
          projets={options}
          onClose={() => {
            setPlanifier(false)
          }}
        />
      ) : null}
    </div>
  )
}
