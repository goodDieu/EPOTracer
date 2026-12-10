import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Briefcase, CircleCheck, CircleX, Globe, Mail } from 'lucide-react'
import { Badge, Button, Card, ConfirmDialog, EmptyState, Modal, PageHeader, Pagination, Select, Textarea, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { api, requete } from '@/lib/api'
import { formatDate, NON_RENSEIGNE } from '@/lib/format'

interface Demande {
  id: string
  entreprise: { raison_sociale: string; secteur_activite: string | null; ville: string | null; site_web: string | null }
  representant: { nom_complet: string; email: string; email_confirme: boolean }
  departement: { id: string; nom: string } | null
  statut: { code: 'EN_ATTENTE' | 'VALIDEE' | 'REFUSEE'; libelle: string }
  motif_refus: string | null
  decide_par: string | null
  decide_le: string | null
  date: string
}

interface PageDemandes {
  data: Demande[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

/** Demandes de compte des entreprises partenaires (chef de département ou administration). */
export function DemandesEntreprisesPage() {
  const toast = useToast()
  const client = useQueryClient()
  const [statut, setStatut] = useState('EN_ATTENTE')
  const [page, setPage] = useState(1)
  const [aValider, setAValider] = useState<Demande | null>(null)
  const [aRefuser, setARefuser] = useState<Demande | null>(null)
  const [motif, setMotif] = useState('')

  const liste = useQuery({
    queryKey: ['demandes-entreprises', statut, page],
    queryFn: () => api.get<PageDemandes>(`/demandes-entreprises${requete({ statut, page })}`),
    placeholderData: keepPreviousData,
  })

  const decision = useMutation({
    mutationFn: ({ demande, valider }: { demande: Demande; valider: boolean }) =>
      api.post<{ message: string }>(`/demandes-entreprises/${demande.id}/${valider ? 'valider' : 'refuser'}`, valider ? undefined : { motif }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      setAValider(null)
      setARefuser(null)
      setMotif('')
      void client.invalidateQueries({ queryKey: ['demandes-entreprises'] })
      void client.invalidateQueries({ queryKey: ['notifications'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-6">
      <PageHeader
        eyebrow="Partenariats"
        title="Demandes des entreprises"
        description="Les entreprises qui souhaitent proposer des sujets ou suivre des projets demandent un compte partenaire."
        icon={<Briefcase aria-hidden className="size-5" />}
      />
      <div className="max-w-xs">
        <Select
          id="filtre-demandes"
          label="Afficher"
          options={[
            { value: 'EN_ATTENTE', label: 'En attente' },
            { value: 'VALIDEE', label: 'Validées' },
            { value: 'REFUSEE', label: 'Refusées' },
          ]}
          value={statut}
          onChange={(e) => {
            setStatut(e.target.value)
            setPage(1)
          }}
        />
      </div>

      {liste.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : liste.isError ? (
        <ErreurRequete erreur={liste.error} onRessayer={() => void liste.refetch()} />
      ) : !liste.data.data.length ? (
        <Card>
          <EmptyState icon={<Briefcase aria-hidden className="size-7" />} title="Aucune demande" description="Les nouvelles demandes vous sont aussi signalées par une notification." />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
          {liste.data.data.map((d) => (
            <Card key={d.id} className="flex flex-col gap-3 p-5">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <p className="font-semibold text-fg">{d.entreprise.raison_sociale}</p>
                  <p className="text-sm text-fg-muted">{[d.entreprise.secteur_activite, d.entreprise.ville].filter(Boolean).join(' · ') || 'Secteur non précisé'}</p>
                </div>
                <Badge tone={d.statut.code === 'VALIDEE' ? 'success' : d.statut.code === 'REFUSEE' ? 'danger' : 'warning'}>{d.statut.libelle}</Badge>
              </div>
              <dl className="flex flex-col gap-1 text-sm">
                <div className="flex gap-2">
                  <dt className="text-fg-muted">Représentant :</dt>
                  <dd className="text-fg">{d.representant.nom_complet}</dd>
                </div>
                <div className="flex items-center gap-2">
                  <Mail aria-hidden className="size-4 text-fg-muted" />
                  <dd className="text-fg">{d.representant.email}</dd>
                  {!d.representant.email_confirme ? <Badge tone="info">E-mail non confirmé</Badge> : null}
                </div>
                {d.entreprise.site_web ? (
                  <div className="flex items-center gap-2">
                    <Globe aria-hidden className="size-4 text-fg-muted" />
                    <a href={d.entreprise.site_web} target="_blank" rel="noreferrer noopener" className="text-forest hover:underline">
                      {d.entreprise.site_web}
                    </a>
                  </div>
                ) : null}
                <div className="flex gap-2">
                  <dt className="text-fg-muted">Département :</dt>
                  <dd className="text-fg">{d.departement?.nom ?? NON_RENSEIGNE}</dd>
                </div>
                <div className="flex gap-2">
                  <dt className="text-fg-muted">Demande du :</dt>
                  <dd className="text-fg">{formatDate(d.date)}</dd>
                </div>
                {d.decide_par ? (
                  <p className="text-xs text-fg-muted">
                    Décision de {d.decide_par} le {formatDate(d.decide_le)}
                    {d.motif_refus ? ` · motif : ${d.motif_refus}` : ''}
                  </p>
                ) : null}
              </dl>
              {d.statut.code === 'EN_ATTENTE' ? (
                <div className="mt-auto flex justify-end gap-2">
                  <Button
                    variant="secondary"
                    icon={<CircleX aria-hidden className="size-4" />}
                    onClick={() => {
                      setARefuser(d)
                    }}
                  >
                    Refuser
                  </Button>
                  <Button
                    icon={<CircleCheck aria-hidden className="size-4" />}
                    onClick={() => {
                      setAValider(d)
                    }}
                  >
                    Valider
                  </Button>
                </div>
              ) : null}
            </Card>
          ))}
        </div>
      )}
      {liste.data ? <Pagination meta={liste.data.meta} onPage={setPage} /> : null}

      {aValider ? (
        <ConfirmDialog
          open
          danger={false}
          title="Valider le compte partenaire"
          confirmLabel="Valider"
          icon={<CircleCheck aria-hidden className="size-4" />}
          loading={decision.isPending}
          onClose={() => {
            setAValider(null)
          }}
          onConfirm={() => {
            decision.mutate({ demande: aValider, valider: true })
          }}
        >
          <p>
            {aValider.representant.nom_complet} ({aValider.entreprise.raison_sociale}) pourra se connecter et sera prévenu par e-mail.
          </p>
        </ConfirmDialog>
      ) : null}

      <Modal
        open={aRefuser !== null}
        title="Refuser la demande"
        onClose={() => {
          setARefuser(null)
        }}
        footer={
          <>
            <Button
              variant="secondary"
              onClick={() => {
                setARefuser(null)
              }}
            >
              Annuler
            </Button>
            <Button
              variant="danger"
              disabled={motif.trim().length < 5}
              loading={decision.isPending}
              icon={<CircleX aria-hidden className="size-4" />}
              onClick={() => {
                if (aRefuser) decision.mutate({ demande: aRefuser, valider: false })
              }}
            >
              Refuser
            </Button>
          </>
        }
      >
        <Textarea
          placeholder="ex. Informations de l’entreprise incomplètes"
          id="motif-refus"
          label="Motif communiqué à l'entreprise"
          hint="5 caractères au moins."
          value={motif}
          onChange={(e) => {
            setMotif(e.target.value)
          }}
        />
      </Modal>
    </div>
  )
}
