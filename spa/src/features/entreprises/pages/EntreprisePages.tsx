import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Award, Download, FileStack, FolderKanban, Handshake, Send, X } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Button, Card, CardBody, EmptyState, PageHeader, Pagination, SearchInput, Tabs, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { ExportMenu } from '@/features/rapports/ExportMenu'
import { documentsApi } from '@/features/suivi/api'
import { MotifModal } from '@/features/suivi/components/MotifModal'
import { formatTaille } from '@/features/suivi/libelles'
import { formatDateHeure } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { entreprisesApi } from '../api'
import { EvaluationModal } from '../components/Evaluations'
import type { ProjetDisponible, ProjetParraine } from '../types'

const TON_DEMANDE = { EN_ATTENTE: 'info', ACCEPTEE: 'success', REFUSEE: 'danger', ANNULEE: 'neutral' } as const

export function ProjetsDisponiblesPage() {
  const toast = useToast()
  const client = useQueryClient()
  const { page, changer, filtres } = useFiltresUrl(['q'] as const)
  const [cible, setCible] = useState<ProjetDisponible | null>(null)
  const projets = useQuery({ queryKey: ['entreprise', 'disponibles', filtres.q, page], queryFn: () => entreprisesApi.disponibles({ q: filtres.q, page }), placeholderData: keepPreviousData })
  const demande = useMutation({
    mutationFn: ({ id, message }: { id: string; message: string }) => entreprisesApi.demander(id, message),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['entreprise'] })
      setCible(null)
    },
  })
  const liste = projets.data?.data ?? []
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace entreprise"
        title="Projets à parrainer"
        description="Projets en réalisation ou soutenus sans entreprise marraine. Le chef de département examine chaque demande."
        icon={<Handshake aria-hidden className="size-5" />}
      />
      <SearchInput
        value={filtres.q}
        onChange={(v) => {
          changer('q', v)
        }}
        placeholder="Titre ou mot clé"
        label="Rechercher un projet"
      />
      {projets.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : projets.isError ? (
        <ErreurRequete erreur={projets.error} onRessayer={() => void projets.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<Handshake aria-hidden className="size-6" />} title="Aucun projet ouvert au parrainage" />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {liste.map((p) => (
            <article key={p.id} aria-label={`Projet ${p.titre}`} className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-5 shadow-card">
              <div className="flex items-start gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-[10px] bg-forest-soft text-forest">
                  <FolderKanban aria-hidden className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                  <h2 className="font-extrabold text-fg">{p.titre}</h2>
                  <p className="text-xs text-fg-subtle">
                    {p.departement} · {p.statut}
                  </p>
                </div>
                <Badge tone="primary">{p.type_projet}</Badge>
              </div>
              {p.description ? <p className="line-clamp-3 text-sm text-fg-muted">{p.description}</p> : null}
              {p.mots_cles.length ? (
                <div className="flex flex-wrap gap-1">
                  {p.mots_cles.map((m) => (
                    <Badge key={m}>{m}</Badge>
                  ))}
                </div>
              ) : null}
              <div className="mt-auto flex justify-end">
                {p.demande_en_attente ? (
                  <Badge tone="info">Demande en attente</Badge>
                ) : (
                  <Button
                    size="sm"
                    icon={<Handshake aria-hidden className="size-4" />}
                    onClick={() => {
                      setCible(p)
                    }}
                  >
                    Proposer un parrainage
                  </Button>
                )}
              </div>
            </article>
          ))}
        </div>
      )}
      {projets.data && projets.data.meta.last_page > 1 ? (
        <Pagination
          meta={projets.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
      {cible ? (
        <MotifModal
          title={`Parrainer « ${cible.titre} »`}
          label="Votre proposition (matériel, accompagnement, stage…)"
          confirmLabel="Envoyer la demande"
          danger={false}
          minimum={0}
          icon={<Send aria-hidden className="size-4" />}
          loading={demande.isPending}
          erreur={demande.error}
          onConfirm={(message) => {
            demande.mutate({ id: cible.id, message })
          }}
          onClose={() => {
            setCible(null)
          }}
        />
      ) : null}
    </div>
  )
}

export function ProjetsSuivisPage() {
  const toast = useToast()
  const client = useQueryClient()
  const [onglet, setOnglet] = useState<'parraines' | 'demandes'>('parraines')
  const [evaluation, setEvaluation] = useState<ProjetParraine | null>(null)
  const parraines = useQuery({ queryKey: ['entreprise', 'parraines'], queryFn: () => entreprisesApi.parraines() })
  const demandes = useQuery({ queryKey: ['entreprise', 'demandes'], queryFn: () => entreprisesApi.demandes(), enabled: onglet === 'demandes' })
  const annulation = useMutation({
    mutationFn: (id: string) => entreprisesApi.annuler(id),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['entreprise'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace entreprise"
        title="Projets suivis"
        description="Les projets que votre entreprise parraine, leurs livrables partagés et leur évaluation après la soutenance."
        icon={<FolderKanban aria-hidden className="size-5" />}
        actions={<ExportMenu type="projets" />}
      />
      <Tabs<'parraines' | 'demandes'>
        label="Rubrique"
        actif={onglet}
        onChange={setOnglet}
        onglets={[
          { cle: 'parraines', libelle: 'Projets parrainés' },
          { cle: 'demandes', libelle: 'Mes demandes de parrainage' },
        ]}
      />
      {onglet === 'parraines' ? (
        parraines.isPending ? (
          <ChargementPage label="Chargement…" />
        ) : parraines.isError ? (
          <ErreurRequete erreur={parraines.error} onRessayer={() => void parraines.refetch()} />
        ) : !parraines.data.length ? (
          <Card>
            <EmptyState icon={<FolderKanban aria-hidden className="size-6" />} title="Aucun projet parrainé" description="Proposez un parrainage depuis « Projets à parrainer »." />
          </Card>
        ) : (
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {parraines.data.map((p) => (
              <article key={p.id} aria-label={`Projet ${p.titre}`} className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-5 shadow-card">
                <div>
                  <Link to={`/projets/${p.id}`} className="font-extrabold text-fg hover:text-forest hover:underline">
                    {p.titre}
                  </Link>
                  <p className="text-xs text-fg-subtle">
                    {p.relation} · équipe {p.equipe} · {p.departement} · encadré par {p.encadrants.join(', ') || 'personne pour le moment'}
                  </p>
                </div>
                <div className="flex items-center justify-between text-xs">
                  <span className="font-bold text-fg-muted">{p.statut.libelle}</span>
                  <span className="text-fg-subtle">{p.statut.avancement} %</span>
                </div>
                <div
                  className="h-2 overflow-hidden rounded-full bg-surface-strong"
                  role="progressbar"
                  aria-valuenow={p.statut.avancement}
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-label="Avancement"
                >
                  <div className="h-full rounded-full bg-forest" style={{ width: `${p.statut.avancement}%` }} />
                </div>
                <div className="flex flex-wrap items-center gap-2 text-sm">
                  <Badge icon={<FileStack aria-hidden className="size-3.5" />}>{p.livrables} livrable(s) partagé(s)</Badge>
                  <Link to={`/projets/${p.id}`} className="text-xs font-bold text-forest hover:underline">
                    {p.mes_documents ? `${p.mes_documents} document(s) de l'entreprise` : 'Partager un document avec l’équipe'}
                  </Link>
                  {p.evaluation ? (
                    <Badge tone={p.evaluation.statut === 'Publiée' ? 'success' : 'neutral'}>
                      Évaluation : {p.evaluation.statut}
                      {p.evaluation.note !== null ? ` · ${String(p.evaluation.note).replace('.', ',')} / 20` : ''}
                    </Badge>
                  ) : null}
                  {p.evaluable ? (
                    <Button
                      size="sm"
                      className="ml-auto"
                      icon={<Award aria-hidden className="size-4" />}
                      onClick={() => {
                        setEvaluation(p)
                      }}
                    >
                      Évaluer
                    </Button>
                  ) : null}
                </div>
              </article>
            ))}
          </div>
        )
      ) : demandes.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : demandes.isError ? (
        <ErreurRequete erreur={demandes.error} onRessayer={() => void demandes.refetch()} />
      ) : !demandes.data.length ? (
        <Card>
          <EmptyState icon={<Handshake aria-hidden className="size-6" />} title="Aucune demande" />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {demandes.data.map((d) => (
                <li key={d.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{d.projet.titre}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {d.projet.departement} · envoyée le {formatDateHeure(d.date)}
                      {d.motif_refus ? ` · ${d.motif_refus}` : ''}
                    </span>
                  </span>
                  <Badge tone={TON_DEMANDE[d.statut.code]}>{d.statut.libelle}</Badge>
                  {d.statut.code === 'EN_ATTENTE' ? (
                    <Button
                      size="sm"
                      variant="ghost"
                      icon={<X aria-hidden className="size-4" />}
                      loading={annulation.isPending}
                      onClick={() => {
                        annulation.mutate(d.id)
                      }}
                    >
                      Annuler
                    </Button>
                  ) : null}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {evaluation ? (
        <EvaluationModal
          projet={evaluation}
          onClose={() => {
            setEvaluation(null)
          }}
        />
      ) : null}
    </div>
  )
}

export function DocumentsPartagesPage() {
  const toast = useToast()
  const { page, changer } = useFiltresUrl([] as const)
  const documents = useQuery({ queryKey: ['entreprise', 'documents', page], queryFn: () => entreprisesApi.documents(page), placeholderData: keepPreviousData })
  const liste = documents.data?.data ?? []
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace entreprise"
        title="Documents partagés"
        description="Les livrables que le chef de département a ouverts à votre entreprise."
        icon={<FileStack aria-hidden className="size-5" />}
      />
      {documents.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : documents.isError ? (
        <ErreurRequete erreur={documents.error} onRessayer={() => void documents.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<FileStack aria-hidden className="size-6" />} title="Aucun document partagé" />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {liste.map((d) => (
                <li key={d.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{d.nom}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {d.projet.titre} · {d.type.libelle} · {formatTaille(d.taille)} · {formatDateHeure(d.depose_le)}
                    </span>
                  </span>
                  <Button
                    size="sm"
                    variant="secondary"
                    icon={<Download aria-hidden className="size-4" />}
                    onClick={() =>
                      void documentsApi.telecharger(d).catch((e: unknown) => {
                        toast.show(messageErreur(e), 'error')
                      })
                    }
                  >
                    Télécharger
                  </Button>
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {documents.data && documents.data.meta.last_page > 1 ? (
        <Pagination
          meta={documents.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
    </div>
  )
}
