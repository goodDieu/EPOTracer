import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileSpreadsheet, ListChecks, Pencil, Plus, Trash2, Upload } from 'lucide-react'
import { Badge, Button, Card, ConfirmDialog, DataTable, IconButton, PageHeader, Pagination, SearchInput, Select, StatCard, useToast, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateCourte, NON_RENSEIGNE } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { adminApi } from '../api'
import { EtudiantAutoriseModal } from '../components/EtudiantAutoriseModal'
import { ImportListeModal } from '../components/ImportListeModal'
import { enOptions, useClassesOptions, useDepartementsOptions, useFilieresOptions } from '../hooks'
import type { EtudiantAutorise } from '../types'

/** Liste officielle : sert à activer automatiquement les étudiants de l'établissement. */
export function ListeOfficiellePage() {
  const toast = useToast()
  const client = useQueryClient()
  const { filtres, page, changer, changerPlusieurs } = useFiltresUrl(['q', 'statut', 'departement_id', 'filiere_id', 'classe_id'] as const)
  const [importOuvert, setImportOuvert] = useState(false)
  const [edition, setEdition] = useState<{ ouvert: boolean; ligne: EtudiantAutorise | null }>({ ouvert: false, ligne: null })
  const [aSupprimer, setASupprimer] = useState<EtudiantAutorise | null>(null)
  const departements = useDepartementsOptions()
  const filieres = useFilieresOptions(filtres.departement_id || undefined)
  const classes = useClassesOptions(undefined, filtres.filiere_id || undefined)

  const liste = useQuery({
    queryKey: ['admin', 'liste-officielle', filtres, page],
    queryFn: () => adminApi.listeOfficielle.lister({ ...filtres, page }),
    placeholderData: keepPreviousData,
  })

  const suppression = useMutation({
    mutationFn: (id: string) => adminApi.listeOfficielle.supprimer(id),
    onSuccess: () => {
      toast.show('Ligne supprimée de la liste officielle.', 'success')
      setASupprimer(null)
      void client.invalidateQueries({ queryKey: ['admin', 'liste-officielle'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  const stats = liste.data?.statistiques
  const colonnes: Colonne<EtudiantAutorise>[] = [
    { cle: 'ine', titre: 'INE', rendu: (l) => <span className="font-mono text-xs">{l.ine}</span> },
    { cle: 'email', titre: 'E-mail', rendu: (l) => l.email },
    {
      cle: 'rattachement',
      titre: 'Département · filière · classe',
      rendu: (l) => (
        <div className="flex flex-col">
          <span>{l.departement.nom}</span>
          <span className="text-xs text-fg-muted">
            {l.filiere?.nom ?? 'Filière non précisée'} · {l.classe?.nom ?? 'Classe non précisée'}
          </span>
        </div>
      ),
    },
    {
      cle: 'statut',
      titre: 'Inscription',
      rendu: (l) =>
        l.inscrit ? (
          <div className="flex flex-col items-start gap-0.5">
            <Badge tone="success">Inscrit</Badge>
            <span className="text-xs text-fg-muted">
              {l.compte?.nom_complet} · {formatDateCourte(l.inscrit_le)}
            </span>
          </div>
        ) : (
          <Badge tone="neutral">Pas encore inscrit</Badge>
        ),
    },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (l) => (
        <div className="flex justify-end gap-1">
          <IconButton
            label={`Modifier la ligne ${l.ine}`}
            onClick={() => {
              setEdition({ ouvert: true, ligne: l })
            }}
          >
            <Pencil aria-hidden className="size-4" />
          </IconButton>
          <IconButton
            label={`Supprimer la ligne ${l.ine}`}
            onClick={() => {
              setASupprimer(l)
            }}
          >
            <Trash2 aria-hidden className="size-4 text-danger" />
          </IconButton>
        </div>
      ),
    },
  ]

  return (
    <div className="mx-auto flex max-w-7xl flex-col gap-6">
      <PageHeader
        eyebrow="Administration"
        title="Liste officielle des étudiants"
        description="Un étudiant présent dans cette liste (même INE et même e-mail) est activé dès qu'il confirme son adresse."
        icon={<ListChecks aria-hidden className="size-5" />}
        actions={
          <>
            <Button
              variant="secondary"
              icon={<Plus aria-hidden className="size-4" />}
              onClick={() => {
                setEdition({ ouvert: true, ligne: null })
              }}
            >
              Ajouter un étudiant
            </Button>
            <Button
              icon={<Upload aria-hidden className="size-4" />}
              onClick={() => {
                setImportOuvert(true)
              }}
            >
              Importer un fichier
            </Button>
          </>
        }
      />

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <StatCard label="Étudiants dans la liste" valeur={stats?.total ?? NON_RENSEIGNE} icone={<FileSpreadsheet aria-hidden className="size-5" />} />
        <StatCard label="Déjà inscrits" valeur={stats?.inscrits ?? NON_RENSEIGNE} icone={<ListChecks aria-hidden className="size-5" />} ton="info" />
        <StatCard label="Pas encore inscrits" valeur={stats ? stats.total - stats.inscrits : NON_RENSEIGNE} icone={<ListChecks aria-hidden className="size-5" />} ton="warning" />
      </div>

      <Card>
        <div className="grid grid-cols-1 gap-3 border-b border-border p-4 md:grid-cols-5 md:items-end">
          <SearchInput
            value={filtres.q}
            onChange={(v) => {
              changer('q', v)
            }}
            placeholder="INE, e-mail ou nom"
            label="Rechercher dans la liste"
          />
          <Select
            id="filtre-departement"
            label="Département"
            placeholder="Tous les départements"
            options={enOptions(departements.data)}
            value={filtres.departement_id}
            onChange={(e) => {
              changerPlusieurs({ departement_id: e.target.value, filiere_id: '', classe_id: '' })
            }}
          />
          <Select
            id="filtre-filiere"
            label="Filière"
            placeholder="Toutes les filières"
            disabled={!filtres.departement_id}
            options={enOptions(filieres.data)}
            value={filtres.filiere_id}
            onChange={(e) => {
              changerPlusieurs({ filiere_id: e.target.value, classe_id: '' })
            }}
          />
          <Select
            id="filtre-classe"
            label="Classe"
            placeholder="Toutes les classes"
            disabled={!filtres.filiere_id}
            options={enOptions(classes.data)}
            value={filtres.classe_id}
            onChange={(e) => {
              changer('classe_id', e.target.value)
            }}
          />
          <Select
            id="filtre-statut"
            label="Inscription"
            placeholder="Tous"
            options={[
              { value: 'inscrit', label: 'Inscrits' },
              { value: 'non_inscrit', label: 'Pas encore inscrits' },
            ]}
            value={filtres.statut}
            onChange={(e) => {
              changer('statut', e.target.value)
            }}
          />
        </div>
        <DataTable
          legende="Liste officielle des étudiants"
          colonnes={colonnes}
          lignes={liste.data?.data}
          cleLigne={(l) => l.id}
          chargement={liste.isPending}
          vide={{
            titre: 'La liste officielle est vide',
            description: "Importez le fichier de la scolarité pour activer automatiquement les étudiants de l'établissement.",
            icone: <Upload aria-hidden className="size-7" />,
          }}
        />
        {liste.data ? (
          <Pagination
            meta={liste.data.meta}
            onPage={(p) => {
              changer('page', p)
            }}
          />
        ) : null}
      </Card>

      <ImportListeModal
        open={importOuvert}
        onClose={() => {
          setImportOuvert(false)
        }}
      />
      <EtudiantAutoriseModal
        open={edition.ouvert}
        ligne={edition.ligne}
        onClose={() => {
          setEdition({ ouvert: false, ligne: null })
        }}
      />
      {aSupprimer ? (
        <ConfirmDialog
          open
          title="Retirer de la liste officielle"
          confirmLabel="Retirer"
          loading={suppression.isPending}
          onClose={() => {
            setASupprimer(null)
          }}
          onConfirm={() => {
            suppression.mutate(aSupprimer.id)
          }}
        >
          <p>
            L'étudiant {aSupprimer.ine} ({aSupprimer.email}) sera retiré de la liste. {aSupprimer.inscrit ? 'Son compte reste actif.' : 'Il devra être activé manuellement s’il s’inscrit.'}
          </p>
        </ConfirmDialog>
      ) : null}
    </div>
  )
}
