import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArchiveRestore, Eye, EyeOff, FolderCog, Library, Plus, Trash2, Upload } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Button, Card, DataTable, PageHeader, Pagination, SearchInput, Tabs, useToast, type Colonne } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { messageErreur } from '@/features/auth/errors'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { anterieursApi } from '../api'
import { ImportArchivesModal } from '../components/ImportArchivesModal'
import { RUBRIQUES, type Archive } from '../types'

type Statut = '' | 'brouillon' | 'publie' | 'a_completer' | 'corbeille'

/** Gestion des projets antérieurs archivés : brouillons, publication, rubriques à compléter, corbeille. */
export function GestionArchivesPage() {
  const moi = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const admin = moi.type_profil.code === 'ADMINISTRATEUR'
  const { page, changer, filtres } = useFiltresUrl(['q', 'statut'] as const)
  const statut = filtres.statut as Statut
  const [import_, setImport] = useState(false)
  const liste = useQuery({
    queryKey: ['projets-archives', 'gestion', filtres, page],
    queryFn: () => anterieursApi.gestion({ q: filtres.q, statut, page }),
    placeholderData: keepPreviousData,
  })
  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['projets-archives'] })
    void client.invalidateQueries({ queryKey: ['base-connaissances'] })
  }
  const action = useMutation({
    mutationFn: ({ type, a }: { type: 'publier' | 'retirer' | 'corbeille' | 'restaurer'; a: Archive }) =>
      type === 'publier'
        ? anterieursApi.publier(a.id, true)
        : type === 'retirer'
          ? anterieursApi.publier(a.id, false)
          : type === 'corbeille'
            ? anterieursApi.supprimer(a.id)
            : anterieursApi.restaurer(a.id),
    onSuccess: (_, { type, a }) => {
      const messages = { publier: 'publié', retirer: 'retiré de la publication', corbeille: 'mis à la corbeille', restaurer: 'restauré' }
      toast.show(`« ${a.titre} » ${messages[type]}.`, 'success')
      rafraichir()
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  const colonnes: Colonne<Archive>[] = [
    {
      cle: 'titre',
      titre: 'Projet',
      rendu: (a) => (
        <span className="flex flex-col">
          {a.supprime ? (
            <span className="font-semibold text-fg">{a.titre}</span>
          ) : (
            <Link to={`/projets-anterieurs/archives/${a.id}`} className="font-semibold text-forest hover:underline">
              {a.titre}
            </Link>
          )}
          <span className="text-xs text-fg-muted">{[a.annee, admin ? a.departement.nom : null, a.reference].filter(Boolean).join(' · ')}</span>
        </span>
      ),
    },
    { cle: 'statut', titre: 'Publication', rendu: (a) => (a.supprime ? <Badge tone="danger">Corbeille</Badge> : <Badge tone={a.publie ? 'success' : 'neutral'}>{a.publie ? 'Publié' : 'Brouillon'}</Badge>) },
    {
      cle: 'completude',
      titre: 'Complétude',
      rendu: (a) => (
        <span className="flex min-w-36 flex-col gap-1" title={a.completude.rubriques_manquantes.map((r) => RUBRIQUES[r] ?? r).join(', ') || 'Fiche complète'}>
          <span className="h-1.5 w-full overflow-hidden rounded-full bg-surface-strong" aria-hidden>
            <span className="block h-full rounded-full bg-forest" style={{ width: `${String(a.completude.pourcentage)}%` }} />
          </span>
          <span className="text-xs text-fg-muted">
            {a.completude.pourcentage} %{a.completude.rubriques_manquantes.length ? ` · manque : ${a.completude.rubriques_manquantes.map((r) => (RUBRIQUES[r] ?? r).toLowerCase()).join(', ')}` : ''}
          </span>
        </span>
      ),
    },
    {
      cle: 'actions',
      titre: 'Actions',
      rendu: (a) =>
        a.supprime ? (
          <Button size="sm" variant="secondary" icon={<ArchiveRestore aria-hidden className="size-4" />} onClick={() => { action.mutate({ type: 'restaurer', a }); }}>
            Restaurer
          </Button>
        ) : (
          <span className="flex flex-wrap gap-1.5">
            <Button
              size="sm"
              variant={a.publie ? 'secondary' : 'primary'}
              icon={a.publie ? <EyeOff aria-hidden className="size-4" /> : <Eye aria-hidden className="size-4" />}
              onClick={() => { action.mutate({ type: a.publie ? 'retirer' : 'publier', a }); }}
            >
              {a.publie ? 'Retirer' : 'Publier'}
            </Button>
            <Button size="sm" variant="ghost" aria-label={`Mettre « ${a.titre} » à la corbeille`} icon={<Trash2 aria-hidden className="size-4" />} onClick={() => { action.mutate({ type: 'corbeille', a }); }} />
          </span>
        ),
    },
  ]

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Projets antérieurs"
        title="Gérer les projets antérieurs"
        description={admin ? 'Tous les départements. Les fiches importées arrivent en brouillon : complétez-les puis publiez-les.' : 'Projets de votre département. Les fiches importées arrivent en brouillon : complétez-les puis publiez-les.'}
        icon={<FolderCog aria-hidden className="size-5" />}
        actions={
          <div className="flex flex-wrap gap-2">
            <Link
              to="/projets-anterieurs"
              className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-3 text-[0.86rem] font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
            >
              <Library aria-hidden className="size-4" /> Consulter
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
        }
      />
      <Tabs<Statut>
        label="Filtrer les projets"
        actif={statut}
        onChange={(s) => {
          changer('statut', s)
        }}
        onglets={[
          { cle: '', libelle: 'Tous' },
          { cle: 'brouillon', libelle: 'Brouillons' },
          { cle: 'publie', libelle: 'Publiés' },
          { cle: 'a_completer', libelle: 'À compléter' },
          { cle: 'corbeille', libelle: 'Corbeille' },
        ]}
      />
      <div className="max-w-md">
        <SearchInput
          value={filtres.q}
          onChange={(v) => {
            changer('q', v)
          }}
          placeholder="Titre, référence ou année"
          label="Rechercher"
        />
      </div>
      <Card>
        <DataTable
          legende="Projets antérieurs archivés"
          colonnes={colonnes}
          lignes={liste.data?.data}
          cleLigne={(a) => a.id}
          chargement={liste.isPending}
          vide={{ titre: statut === 'corbeille' ? 'La corbeille est vide' : 'Aucun projet antérieur', description: 'Ajoutez un projet ou importez un fichier.', icone: <Library aria-hidden className="size-7" /> }}
        />
      </Card>
      {liste.data && liste.data.meta.last_page > 1 ? (
        <Pagination
          meta={liste.data.meta}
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
    </div>
  )
}

export default GestionArchivesPage
