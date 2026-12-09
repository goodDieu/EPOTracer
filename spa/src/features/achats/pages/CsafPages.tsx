import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { PiggyBank, ReceiptText, ShoppingCart, Wallet } from 'lucide-react'
import { Badge, Card, CardBody, DataTable, EmptyState, PageHeader, Pagination, SearchInput, Tabs, type Colonne, ChargementPage, ErreurRequete } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { formatDateHeure, formatFcfa } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { achatsApi } from '../api'
import { DecisionCsafModal } from '../components/DecisionCsafModal'
import { TableauBudgets } from '../components/TableauBudgets'
import { TON_APPRO, TON_LISTE } from '../statut'
import type { ListeAchat } from '../types'
import { MesAchatsPage } from './MesAchatsPage'
import { ExportMenu } from '@/features/rapports/ExportMenu'

type Filtre = 'a_traiter' | 'a_transmettre' | 'toutes'

/** « Listes d'achat » : l'étudiant voit celles de son équipe, le CSAF la file de traitement. */
export function ListesAchatPage() {
  const moi = useUtilisateur()
  return moi.type_profil.code === 'CSAF' ? <FileCsaf /> : <MesAchatsPage />
}

function FileCsaf() {
  const { page, changer, filtres } = useFiltresUrl(['filtre', 'q'] as const)
  const filtre: Filtre = (filtres.filtre as Filtre | '') || 'a_traiter'
  const [ouverte, setOuverte] = useState<ListeAchat | null>(null)
  const parametres: Record<string, string | number> = { a_traiter: { statut: 'SOUMISE' }, a_transmettre: { a_transmettre: 1 }, toutes: {} }[filtre]
  const listes = useQuery({ queryKey: ['listes-achat', 'csaf', filtre, filtres.q, page], queryFn: () => achatsApi.file({ ...parametres, q: filtres.q, page }), placeholderData: keepPreviousData })
  const colonnes: Colonne<ListeAchat>[] = [
    {
      cle: 'equipe',
      titre: 'Équipe et projet',
      rendu: (l) => (
        <button
          type="button"
          className="flex flex-col text-left hover:text-forest"
          onClick={() => {
            setOuverte(l)
          }}
        >
          <strong className="text-fg">{l.projet.equipe}</strong>
          <span className="text-xs text-fg-subtle">{l.projet.titre}</span>
        </button>
      ),
    },
    { cle: 'type', titre: 'Liste', rendu: (l) => `${l.type.libelle} · v${l.version}` },
    { cle: 'soumise', titre: 'Soumise le', rendu: (l) => formatDateHeure(l.soumise_le) },
    { cle: 'total', titre: 'Total', className: 'text-right', rendu: (l) => <strong>{formatFcfa(l.total_valide ?? l.total_estime)}</strong> },
    { cle: 'statut', titre: 'Statut', rendu: (l) => (l.transmise ? <Badge tone="info">Transmise</Badge> : <Badge tone={TON_LISTE[l.statut.code]}>{l.statut.libelle}</Badge>) },
  ]
  const enCours = ouverte ? (listes.data?.data.find((l) => l.id === ouverte.id) ?? ouverte) : null

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace CSAF"
        title="Listes d'achat à traiter"
        description="Vérifiez chaque liste au regard du budget de l'équipe : accordez les quantités, amendez ou rejetez avec un motif, puis transmettez au laboratoire."
        icon={<ShoppingCart aria-hidden className="size-5" />}
        actions={<ExportMenu type="listes_achat" />}
      />
      <div className="flex flex-wrap items-center gap-3">
        <Tabs<Filtre>
          label="Filtre"
          actif={filtre}
          onChange={(f) => {
            changer('filtre', f === 'a_traiter' ? '' : f)
          }}
          onglets={[
            { cle: 'a_traiter', libelle: 'À traiter' },
            { cle: 'a_transmettre', libelle: 'À transmettre' },
            { cle: 'toutes', libelle: 'Toutes' },
          ]}
        />
        <div className="min-w-64 flex-1">
          <SearchInput
            value={filtres.q}
            onChange={(v) => {
              changer('q', v)
            }}
            placeholder="Équipe ou projet"
            label="Rechercher une liste"
          />
        </div>
      </div>
      <Card>
        <DataTable
          legende="Listes d'achat"
          colonnes={colonnes}
          lignes={listes.data?.data}
          cleLigne={(l) => l.id}
          chargement={listes.isPending}
          vide={{ titre: 'Aucune liste dans cette file', icone: <ShoppingCart aria-hidden className="size-7" /> }}
        />
      </Card>
      {listes.data && listes.data.meta.last_page > 1 ? (
        <Pagination
          meta={listes.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
      {enCours ? (
        <DecisionCsafModal
          key={enCours.id + enCours.statut.code}
          liste={enCours}
          onClose={() => {
            setOuverte(null)
          }}
        />
      ) : null}
    </div>
  )
}

export function BudgetsPage() {
  const [q, setQ] = useState('')
  const budgets = useQuery({ queryKey: ['budgets', q], queryFn: () => achatsApi.budgets(q) })
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace CSAF"
        title="Budgets et dépenses"
        description="Budget alloué à chaque équipe, montants engagés par les listes validées et dépense réelle constatée à la réception."
        icon={<PiggyBank aria-hidden className="size-5" />}
        actions={<ExportMenu type="budgets" />}
      />
      <SearchInput value={q} onChange={setQ} placeholder="Équipe ou projet" label="Rechercher une équipe" />
      <Card>
        <TableauBudgets lignes={budgets.data} chargement={budgets.isPending} gerer />
      </Card>
    </div>
  )
}

export function DepensesDepartementPage() {
  const [q, setQ] = useState('')
  const depenses = useQuery({ queryKey: ['budgets', 'departement', q], queryFn: () => achatsApi.depensesDepartement(q) })
  const total = (depenses.data ?? []).reduce((t, l) => t + l.depense_ecole, 0)
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Département"
        title="Dépenses du département"
        description={`Budgets et dépenses réelles des équipes de l'année ouverte. Total dépensé : ${formatFcfa(total)}.`}
        icon={<Wallet aria-hidden className="size-5" />}
        actions={<ExportMenu type="budgets" />}
      />
      <SearchInput value={q} onChange={setQ} placeholder="Équipe ou projet" label="Rechercher une équipe" />
      <Card>
        <TableauBudgets lignes={depenses.data} chargement={depenses.isPending} gerer={false} />
      </Card>
    </div>
  )
}

export function RapportsApprovisionnementPage() {
  const { page, changer } = useFiltresUrl([] as const)
  const rapports = useQuery({ queryKey: ['rapports-approvisionnement', page], queryFn: () => achatsApi.rapports(page), placeholderData: keepPreviousData })
  const liste = rapports.data?.data ?? []
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace CSAF"
        title="Rapports d'approvisionnement"
        description="Pour chaque liste transmise : montant accordé, articles reçus au prix réel ou indisponibles."
        icon={<ReceiptText aria-hidden className="size-5" />}
        actions={<ExportMenu type="approvisionnements" />}
      />
      {rapports.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : rapports.isError ? (
        <ErreurRequete erreur={rapports.error} onRessayer={() => void rapports.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<ReceiptText aria-hidden className="size-6" />} title="Aucun rapport remis" />
        </Card>
      ) : (
        liste.map((t) => (
          <Card key={t.id}>
            <CardBody>
              <div className="mb-3 flex flex-wrap items-center gap-3">
                <div className="min-w-0 flex-1">
                  <p className="font-extrabold text-fg">{t.projet.titre}</p>
                  <p className="text-xs text-fg-subtle">
                    Équipe {t.projet.equipe} · {t.laboratoire} · rapport du {formatDateHeure(t.rapport?.date)}
                    {t.rapport?.responsable ? ` (${t.rapport.responsable})` : ''}
                  </p>
                </div>
                <Badge tone="primary">Accordé {formatFcfa(t.liste.total_valide)}</Badge>
                <Badge tone="success">Réel {formatFcfa(t.rapport?.total_reel)}</Badge>
              </div>
              <ul className="flex flex-col divide-y divide-border text-sm">
                {t.lignes.map((l) => (
                  <li key={l.id} className="flex flex-wrap items-center gap-3 py-2">
                    <span className="min-w-0 flex-1 text-fg">{l.designation}</span>
                    <span className="text-xs text-fg-subtle">
                      {l.statut.code === 'RECUE' ? `${l.quantite_recue} × ${formatFcfa(l.prix_reel_unitaire)}${l.fournisseur ? ` · ${l.fournisseur}` : ''}` : (l.motif_indisponibilite ?? '')}
                    </span>
                    <Badge tone={TON_APPRO[l.statut.code]}>{l.statut.libelle}</Badge>
                  </li>
                ))}
              </ul>
              {t.rapport?.commentaire ? <p className="mt-2 text-sm text-fg-muted">{t.rapport.commentaire}</p> : null}
            </CardBody>
          </Card>
        ))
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
