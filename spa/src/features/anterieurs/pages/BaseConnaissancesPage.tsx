import { useEffect, useState } from 'react'
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { Archive, Flag, FolderCog, History, Plus, RotateCcw, Upload } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Button, Card, ChargementPage, EmptyState, ErreurRequete, PageHeader, Pagination, SearchInput, Select, useToast } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { projetApi } from '@/features/suivi/api'
import { MotifModal } from '@/features/suivi/components/MotifModal'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { anterieursApi } from '../api'
import { ImportArchivesModal } from '../components/ImportArchivesModal'
import { ETATS_PROTOTYPE, TYPES_PROJET, type ElementBase } from '../types'

const TOUS = 'tous'

/**
 * Base de connaissances de l'école : projets publiés d'EPOTracer et projets antérieurs archivés,
 * de tous les départements. Le département de l'utilisateur est présélectionné.
 */
export function BaseConnaissancesPage() {
  const moi = useUtilisateur()
  const toast = useToast()
  const gestionnaire = moi.type_profil.code === 'ADMINISTRATEUR' || Boolean(moi.chef_departement)
  const { page, changer, filtres } = useFiltresUrl(['q', 'departement', 'annee', 'type_projet', 'etat_prototype'] as const)
  const [import_, setImport] = useState(false)
  const [signale, setSignale] = useState<ElementBase | null>(null)
  const departement = filtres.departement === TOUS ? '' : filtres.departement
  const base = useQuery({
    queryKey: ['base-connaissances', filtres, page],
    queryFn: () =>
      anterieursApi.base({
        q: filtres.q,
        departement_id: departement,
        annee: filtres.annee,
        type_projet: filtres.type_projet,
        etat_prototype: filtres.etat_prototype,
        page,
      }),
    placeholderData: keepPreviousData,
  })
  const monDepartement = base.data?.filtres.mon_departement ?? null

  // Premier affichage : le département de l'utilisateur, qu'il peut élargir à « Tous ».
  useEffect(() => {
    if (filtres.departement === '' && monDepartement) changer('departement', monDepartement)
  }, [filtres.departement, monDepartement, changer])

  const signalement = useMutation({
    mutationFn: ({ id, description }: { id: string; description: string }) => projetApi.signaler(id, description),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      setSignale(null)
    },
  })
  const liste = base.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Base de connaissances"
        title="Projets antérieurs"
        description="Les projets déjà réalisés à l'EPO, dans tous les départements : résumé, état du prototype, difficultés, pistes d'amélioration et ressources. Une équipe peut reprendre un projet pour le prolonger."
        icon={<History aria-hidden className="size-5" />}
        actions={
          gestionnaire ? (
            <div className="flex flex-wrap gap-2">
              <Link
                to="/projets-anterieurs/gestion"
                className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-3 text-[0.86rem] font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
              >
                <FolderCog aria-hidden className="size-4" /> Gérer
              </Link>
              <Button
                variant="secondary"
                icon={<Upload aria-hidden className="size-4" />}
                onClick={() => {
                  setImport(true)
                }}
              >
                Importer
              </Button>
              <Link
                to="/projets-anterieurs/archives/nouveau"
                className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-forest px-3 text-[0.86rem] font-bold text-on-primary hover:bg-forest-deep"
              >
                <Plus aria-hidden className="size-4" /> Ajouter un projet
              </Link>
            </div>
          ) : undefined
        }
      />

      <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-5">
        <div className="md:col-span-2 xl:col-span-1">
          <SearchInput
            value={filtres.q}
            onChange={(v) => {
              changer('q', v)
            }}
            placeholder="Titre, mot clé, résumé"
            label="Rechercher"
          />
        </div>
        <Select
          id="filtre-departement"
          label="Département"
          value={filtres.departement || TOUS}
          options={[{ value: TOUS, label: 'Tous les départements' }, ...(base.data?.filtres.departements ?? []).map((d) => ({ value: d.id, label: d.id === monDepartement ? `${d.nom} (le mien)` : d.nom }))]}
          onChange={(e) => {
            changer('departement', e.target.value)
          }}
        />
        <Select
          id="filtre-annee"
          label="Année"
          placeholder="Toutes les années"
          value={filtres.annee}
          options={(base.data?.filtres.annees ?? []).map((a) => ({ value: a, label: a }))}
          onChange={(e) => {
            changer('annee', e.target.value)
          }}
        />
        <Select
          id="filtre-type"
          label="Type"
          placeholder="Tous les types"
          value={filtres.type_projet}
          options={TYPES_PROJET}
          onChange={(e) => {
            changer('type_projet', e.target.value)
          }}
        />
        <Select
          id="filtre-etat"
          label="État du prototype"
          placeholder="Tous les états"
          value={filtres.etat_prototype}
          options={ETATS_PROTOTYPE}
          onChange={(e) => {
            changer('etat_prototype', e.target.value)
          }}
        />
      </div>

      {base.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : base.isError ? (
        <ErreurRequete erreur={base.error} onRessayer={() => void base.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState
            icon={<History aria-hidden className="size-6" />}
            title="Aucun projet antérieur"
            description={departement ? 'Rien dans ce département avec ces filtres. Essayez « Tous les départements ».' : 'Rien ne correspond à ces filtres.'}
          />
        </Card>
      ) : (
        <ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {liste.map((p) => (
            <li key={`${p.nature}-${p.id}`}>
              <Card className="flex h-full flex-col gap-3 p-4">
                <div className="flex flex-wrap items-center gap-2">
                  <Badge tone={p.nature === 'ARCHIVE' ? 'violet' : 'primary'}>
                    {p.nature === 'ARCHIVE' ? (
                      <>
                        <Archive aria-hidden className="size-3.5" /> Archive
                      </>
                    ) : (
                      'EPOTracer'
                    )}
                  </Badge>
                  <span className="text-xs text-fg-muted">
                    {[p.annee, p.departement.nom, p.type_projet].filter(Boolean).join(' · ')}
                  </span>
                  {p.etat_prototype ? <Badge tone={p.etat_prototype.code === 'FONCTIONNEL' ? 'success' : p.etat_prototype.code === 'PARTIEL' ? 'warning' : 'neutral'}>{p.etat_prototype.libelle}</Badge> : null}
                </div>
                <Link
                  to={p.nature === 'ARCHIVE' ? `/projets-anterieurs/archives/${p.id}` : `/projets/${p.id}`}
                  className="text-[1rem] font-extrabold text-fg hover:text-forest hover:underline"
                >
                  {p.titre}
                </Link>
                {p.resume ? <p className="text-[0.86rem] text-fg-muted">{p.resume}</p> : null}
                {p.mots_cles.length ? (
                  <ul className="flex flex-wrap gap-1.5" aria-label="Mots clés">
                    {p.mots_cles.map((m) => (
                      <li key={m} className="rounded-full bg-surface-strong px-2.5 py-0.5 text-xs text-fg-muted">
                        {m}
                      </li>
                    ))}
                  </ul>
                ) : null}
                {p.nature === 'PROJET' ? (
                  <div className="mt-auto flex flex-wrap gap-2">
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
                ) : null}
              </Card>
            </li>
          ))}
        </ul>
      )}
      {base.data && base.data.meta.last_page > 1 ? (
        <Pagination
          meta={base.data.meta}
          onPage={(p) => {
            changer('page', p)
          }}
        />
      ) : null}
      {import_ ? (
        <ImportArchivesModal
          onClose={() => {
            setImport(false)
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

export default BaseConnaissancesPage
