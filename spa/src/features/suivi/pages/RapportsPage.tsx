import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { FileSearch, FileText } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Card, CardBody, EmptyState, PageHeader, Pagination, Tabs, ChargementPage, ErreurRequete } from '@/components/ui'
import { formatDateHeure } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { documentsApi } from '../api'

/** Rapports déposés par les équipes encadrées, à lire et commenter. */
export default function RapportsPage() {
  const { page, changer, filtres } = useFiltresUrl(['statut'] as const)
  const statut = filtres.statut === 'tous' ? 'tous' : 'a_lire'
  const rapports = useQuery({
    queryKey: ['rapports', statut, page],
    queryFn: () =>
      documentsApi.rapports({
        ...(statut === 'a_lire' ? { statut } : {}),
        page,
      }),
    placeholderData: keepPreviousData,
  })
  const liste = rapports.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace enseignant"
        title="Rapports à lire"
        description="Les rapports déposés par les équipes que vous encadrez. Votre avis est transmis à l'équipe."
        icon={<FileSearch aria-hidden className="size-5" />}
      />
      <Tabs<'a_lire' | 'tous'>
        label="Filtre"
        actif={statut}
        onChange={(s) => {
          changer('statut', s === 'a_lire' ? '' : s)
        }}
        onglets={[
          { cle: 'a_lire', libelle: 'À lire' },
          { cle: 'tous', libelle: 'Tous les rapports' },
        ]}
      />
      {rapports.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : rapports.isError ? (
        <ErreurRequete erreur={rapports.error} onRessayer={() => void rapports.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<FileText aria-hidden className="size-6" />} title={statut === 'a_lire' ? 'Aucun rapport en attente de lecture' : 'Aucun rapport déposé'} />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {liste.map((d) => (
                <li key={d.id} className="flex flex-wrap items-center gap-3 py-3">
                  <FileText aria-hidden className="size-5 text-forest" />
                  <div className="flex min-w-0 flex-1 flex-col">
                    <Link to={`/projets/${d.projet.id}`} className="font-bold text-fg hover:text-forest hover:underline">
                      {d.nom}
                    </Link>
                    <span className="text-xs text-fg-subtle">
                      {d.projet.titre} · équipe {d.projet.equipe} · {formatDateHeure(d.depose_le)}
                    </span>
                  </div>
                  {d.avis.some((a) => a.moi) ? <Badge tone="success">Avis donné</Badge> : <Badge tone="warning">À lire</Badge>}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {rapports.data && rapports.data.meta.last_page > 1 ? (
        <Pagination
          meta={rapports.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
    </div>
  )
}
