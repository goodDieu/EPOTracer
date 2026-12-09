import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ArrowRight, ChevronDown, Download, Globe, ScrollText } from 'lucide-react'
import { Button, Card, EmptyState, Input, PageHeader, Pagination, SearchInput, Select, Spinner, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { requete, telecharger } from '@/lib/api'
import { formatDateHeure } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { adminApi } from '../api'
import type { EntreeJournal } from '../types'

const OBJETS: Record<string, string> = {
  Utilisateur: 'Comptes',
  Departement: 'Départements',
  Filiere: 'Filières',
  Classe: 'Classes',
  Institut: 'Instituts',
  Laboratoire: 'Laboratoires',
  AnneeAcademique: 'Années universitaires',
  EtudiantAutorise: 'Liste officielle',
  ImportEtudiants: 'Imports',
  Etablissement: 'Établissement',
  Entreprise: 'Entreprises',
  DemandeCompteEntreprise: 'Demandes entreprises',
}

/** Journal d'audit lisible : chaque entrée est une phrase, avec son détail et son origine. */
export function JournalAuditPage() {
  const toast = useToast()
  const { filtres, page, changer } = useFiltresUrl(['q', 'action', 'objet', 'du', 'au', 'utilisateur_id'] as const)
  const [export_, setExport] = useState<'csv' | 'xlsx' | null>(null)

  const options = useQuery({ queryKey: ['admin', 'journal', 'filtres'], queryFn: () => adminApi.journal.filtres(), staleTime: 60_000 })
  const journal = useQuery({
    queryKey: ['admin', 'journal', filtres, page],
    queryFn: () => adminApi.journal.lister({ ...filtres, page }),
    placeholderData: keepPreviousData,
  })

  const exporter = async (format: 'csv' | 'xlsx') => {
    setExport(format)
    try {
      await telecharger(`/admin/journal-audit/export${requete({ ...filtres, format })}`, `journal-audit.${format}`)
    } catch (e) {
      toast.show(messageErreur(e), 'error')
    } finally {
      setExport(null)
    }
  }

  const actions = (options.data?.actions ?? []) as { code: string; libelle: string }[]

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-6">
      <PageHeader
        eyebrow="Administration"
        title="Journal d'audit"
        description="Toutes les actions sensibles, dans l'ordre. Aucune entrée ne peut être modifiée ni supprimée."
        icon={<ScrollText aria-hidden className="size-5" />}
        actions={
          <>
            <Button variant="secondary" loading={export_ === 'xlsx'} icon={<Download aria-hidden className="size-4" />} onClick={() => void exporter('xlsx')}>
              Exporter en Excel
            </Button>
            <Button variant="secondary" loading={export_ === 'csv'} icon={<Download aria-hidden className="size-4" />} onClick={() => void exporter('csv')}>
              Exporter en CSV
            </Button>
          </>
        }
      />

      <Card>
        <div className="grid grid-cols-1 gap-3 border-b border-border p-4 md:grid-cols-2 md:items-end lg:grid-cols-5">
          <SearchInput
            value={filtres.q}
            onChange={(v) => {
              changer('q', v)
            }}
            placeholder="Personne, objet ou IP"
            label="Rechercher dans le journal"
          />
          <Select
            id="filtre-action"
            label="Action"
            placeholder="Toutes les actions"
            options={actions.map((a) => ({ value: a.code, label: a.libelle }))}
            value={filtres.action}
            onChange={(e) => {
              changer('action', e.target.value)
            }}
          />
          <Select
            id="filtre-objet"
            label="Objet"
            placeholder="Tous les objets"
            options={(options.data?.objets ?? []).map((o) => ({ value: o, label: OBJETS[o] ?? o }))}
            value={filtres.objet}
            onChange={(e) => {
              changer('objet', e.target.value)
            }}
          />
          <Input
            id="filtre-du"
            type="date"
            label="Du"
            value={filtres.du}
            onChange={(e) => {
              changer('du', e.target.value)
            }}
          />
          <Input
            id="filtre-au"
            type="date"
            label="Au"
            value={filtres.au}
            onChange={(e) => {
              changer('au', e.target.value)
            }}
          />
        </div>

        {journal.isPending ? (
          <div className="flex justify-center py-12">
            <Spinner label="Chargement du journal…" />
          </div>
        ) : !journal.data?.data.length ? (
          <EmptyState icon={<ScrollText aria-hidden className="size-7" />} title="Aucune entrée" description="Aucune action ne correspond à ces filtres." />
        ) : (
          <ol className="divide-y divide-border">
            {journal.data.data.map((e) => (
              <Entree key={e.id} entree={e} />
            ))}
          </ol>
        )}
        {journal.data ? (
          <Pagination
            meta={journal.data.meta}
            onPage={(p) => {
              changer('page', p)
            }}
          />
        ) : null}
      </Card>
    </div>
  )
}

function Entree({ entree }: { entree: EntreeJournal }) {
  const [ouvert, setOuvert] = useState(false)
  const detail = entree.differences.length > 0

  return (
    <li className="flex flex-col gap-2 px-4 py-3">
      <div className="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
        <p className="text-sm text-fg">{entree.phrase}</p>
        <time dateTime={entree.date} className="shrink-0 text-xs text-fg-muted">
          {formatDateHeure(entree.date)}
        </time>
      </div>
      <div className="flex flex-wrap items-center gap-3 text-xs text-fg-muted">
        <span className="rounded-full bg-surface-muted px-2 py-0.5">{entree.action.libelle}</span>
        <span className="inline-flex items-center gap-1">
          <Globe aria-hidden className="size-3.5" />
          {entree.origine.ip ?? 'IP inconnue'} · {entree.origine.navigateur}
        </span>
        {detail ? (
          <button
            type="button"
            aria-expanded={ouvert}
            onClick={() => {
              setOuvert(!ouvert)
            }}
            className="inline-flex items-center gap-1 font-medium text-forest hover:underline"
          >
            <ChevronDown aria-hidden className={`size-3.5 transition-transform ${ouvert ? 'rotate-180' : ''}`} />
            {ouvert ? 'Masquer le détail' : 'Voir le détail'}
          </button>
        ) : null}
      </div>
      {ouvert ? (
        <dl className="grid grid-cols-1 gap-1 rounded-lg bg-surface-muted/60 p-3 text-sm sm:grid-cols-[minmax(8rem,auto)_1fr]">
          {entree.differences.map((d) => (
            <div key={d.champ} className="contents">
              <dt className="font-medium text-fg">{d.champ}</dt>
              <dd className="flex flex-wrap items-center gap-1.5 text-fg-muted">
                {d.avant !== null ? <span className="line-through decoration-red-400/60">{d.avant}</span> : null}
                {d.avant !== null && d.apres !== null ? <ArrowRight aria-label="devient" className="size-3.5" /> : null}
                {d.apres !== null ? <span className="text-fg">{d.apres}</span> : null}
              </dd>
            </div>
          ))}
        </dl>
      ) : null}
    </li>
  )
}
