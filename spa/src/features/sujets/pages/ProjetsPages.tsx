import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { Flag, FolderKanban, GraduationCap, History, RotateCcw, UsersRound } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Button, Card, EmptyState, PageHeader, Pagination, SearchInput, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { projetApi } from '@/features/suivi/api'
import { MotifModal } from '@/features/suivi/components/MotifModal'
import { useUtilisateur } from '@/features/auth/hooks'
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
        {projet.equipe.classe ? ` (${projet.equipe.classe})` : ''} — {projet.equipe.membres.map((m) => m.nom_complet).join(', ')}
      </p>
      <p className="flex items-center gap-1.5 text-[0.86rem] text-fg-muted">
        <GraduationCap aria-hidden className="size-4" />
        {projet.encadrants.length ? projet.encadrants.map((e) => `${e.role} · ${e.nom_complet}`).join(' — ') : 'Encadrement à désigner'}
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

export function ProjetsAnterieursPage() {
  const moi = useUtilisateur()
  const toast = useToast()
  const [signale, setSignale] = useState<Projet | null>(null)
  const signalement = useMutation({
    mutationFn: ({ id, description }: { id: string; description: string }) => projetApi.signaler(id, description),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      setSignale(null)
    },
  })
  const { page, changer, filtres } = useFiltresUrl(['q'] as const)
  const projets = useQuery({
    queryKey: ['projets', 'anterieurs', filtres, page],
    queryFn: () => projetsApi.anterieurs({ ...filtres, page }),
    placeholderData: keepPreviousData,
  })
  const liste = projets.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Base de connaissances"
        title="Projets antérieurs"
        description="Les projets clôturés et publiés de votre département. Une équipe peut reprendre un projet pour le prolonger : son chef rédige alors une idée de continuation."
        icon={<History aria-hidden className="size-5" />}
      />
      <SearchInput
        value={filtres.q}
        onChange={(v) => {
          changer('q', v)
        }}
        placeholder="Titre ou mot clé"
        label="Rechercher un projet antérieur"
      />
      {projets.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : projets.isError ? (
        <ErreurRequete erreur={projets.error} onRessayer={() => void projets.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState
            icon={<History aria-hidden className="size-6" />}
            title="Aucun projet antérieur publié"
            description="Les projets clôturés apparaissent ici une fois publiés dans la base de connaissances."
          />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {liste.map((p) => (
            <ProjetCarte
              key={p.id}
              projet={p}
              action={
                <div className="flex flex-wrap gap-2">
                  <Button
                    size="sm"
                    variant="ghost"
                    icon={<Flag aria-hidden className="size-4" />}
                    onClick={() => {
                      setSignale(p)
                    }}
                  >
                    Signaler un problème
                  </Button>
                  {moi.type_profil.code === 'ETUDIANT' ? (
                    <Link
                      to={`/sujets/nouveau?source=${p.id}`}
                      className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-border bg-surface px-3 text-[0.84rem] font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
                    >
                      <RotateCcw aria-hidden className="size-4" />
                      Continuer ce projet
                    </Link>
                  ) : null}
                </div>
              }
            />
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
      {signale ? (
        <MotifModal
          title="Signaler un problème"
          label="Que faut-il corriger ?"
          confirmLabel="Envoyer le signalement"
          danger={false}
          minimum={10}
          description={`Projet « ${signale.titre} ». Le chef de département sera prévenu.`}
          icon={<Flag aria-hidden className="size-4" />}
          loading={signalement.isPending}
          erreur={signalement.error}
          onConfirm={(description) => {
            signalement.mutate({ id: signale.id, description })
          }}
          onClose={() => {
            setSignale(null)
          }}
        />
      ) : null}
    </div>
  )
}
