import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { FolderKanban, GraduationCap, UsersRound } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Card, EmptyState, PageHeader, Pagination, SearchInput, ChargementPage, ErreurRequete } from '@/components/ui'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { projetsApi } from '../api'
import type { Projet } from '../types'
import { ExportMenu } from '@/features/rapports/ExportMenu'

function ProjetCarte({ projet, action }: { projet: Projet; action?: React.ReactNode }) {
  return (
    <article aria-label={`Projet ${projet.titre}`} className="apparition flex flex-col gap-3 rounded-xl border border-border bg-surface p-5 shadow-card">
      <div className="flex items-start gap-3">
        <span className="grid size-10 shrink-0 place-items-center rounded-[10px] bg-forest-soft text-forest">
          <FolderKanban aria-hidden className="size-5" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <Link to={`/projets/${projet.id}`} className="font-extrabold text-fg hover:text-forest hover:underline">
            {projet.titre}
          </Link>
          <p className="text-xs text-fg-subtle">
            {projet.sujet.origine} · {projet.annee}
          </p>
        </div>
        <Badge tone="primary">{projet.type_projet.code}</Badge>
      </div>
      <div className="flex flex-col gap-1">
        <div className="flex items-center justify-between text-xs">
          <span className="font-bold text-fg-muted">{projet.statut.libelle}</span>
          <span className="text-fg-subtle">{projet.statut.avancement} %</span>
        </div>
        <div className="h-2 overflow-hidden rounded-full bg-surface-strong" role="progressbar" aria-valuenow={projet.statut.avancement} aria-valuemin={0} aria-valuemax={100} aria-label="Avancement">
          <div className="h-full rounded-full bg-forest" style={{ width: `${projet.statut.avancement}%` }} />
        </div>
      </div>
      <p className="flex items-center gap-1.5 text-[0.86rem] text-fg-muted">
        <UsersRound aria-hidden className="size-4" />
        Équipe · <strong className="text-fg">{projet.equipe.nom}</strong>
        {projet.equipe.classe ? ` (${projet.equipe.classe})` : ''} : {projet.equipe.membres.map((m) => m.nom_complet).join(', ')}
      </p>
      <p className="flex items-center gap-1.5 text-[0.86rem] text-fg-muted">
        <GraduationCap aria-hidden className="size-4" />
        {projet.encadrants.length ? projet.encadrants.map((e) => `${e.role} · ${e.nom_complet}`).join(', ') : 'Encadrement à désigner'}
      </p>
      {action ? <div className="flex justify-end">{action}</div> : null}
    </article>
  )
}

export function EquipesEncadreesPage() {
  const { page, changer, filtres } = useFiltresUrl(['q'] as const)
  const projets = useQuery({
    queryKey: ['projets', 'encadres', filtres, page],
    queryFn: () => projetsApi.lister({ ...filtres, page }),
    placeholderData: keepPreviousData,
  })
  const liste = projets.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace enseignant"
        title="Équipes encadrées"
        description="Les équipes dont vous encadrez ou co-encadrez le projet, et leur avancement."
        icon={<GraduationCap aria-hidden className="size-5" />}
        actions={<ExportMenu type="projets" />}
      />
      <SearchInput
        value={filtres.q}
        onChange={(v) => {
          changer('q', v)
        }}
        placeholder="Projet ou équipe"
        label="Rechercher un projet encadré"
      />
      {projets.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : projets.isError ? (
        <ErreurRequete erreur={projets.error} onRessayer={() => void projets.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState
            icon={<GraduationCap aria-hidden className="size-6" />}
            title="Aucune équipe encadrée"
            description="Les équipes apparaissent ici dès qu'elles choisissent un sujet que vous encadrez."
          />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {liste.map((p) => (
            <ProjetCarte key={p.id} projet={p} />
          ))}
        </div>
      )}
      {projets.data && projets.data.meta.last_page > 1 ? (
        <Pagination
          meta={projets.data.meta}
          onPage={(p) => {
            changer('page', p)
          }}
        />
      ) : null}
    </div>
  )
}

