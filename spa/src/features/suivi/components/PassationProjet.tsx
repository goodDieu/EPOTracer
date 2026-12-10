import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, BookUp, ClipboardList, Save } from 'lucide-react'
import { Alert, Badge, Button, ConfirmDialog, EmptyState, Select, Textarea, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { projetApi } from '../api'
import { ETATS_PROTOTYPE } from '../libelles'
import type { ProjetDetail } from '../types'

const STATUTS_PASSATION = ['REALISATION', 'MATERIEL_PRET', 'SOUTENU']

/** Fiche de passation : déposée par le chef d'équipe, état du prototype confirmé par l'encadrant, puis publication. */
export function PassationProjet({ projet }: { projet: ProjetDetail }) {
  const toast = useToast()
  const client = useQueryClient()
  const fiche = useQuery({
    queryKey: ['passation', projet.id],
    queryFn: () => projetApi.passation(projet.id),
  })
  const [publier, setPublier] = useState(false)
  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['passation', projet.id] })
    void client.invalidateQueries({ queryKey: ['projet', projet.id] })
  }
  const publication = useMutation({
    mutationFn: () => projetApi.publier(projet.id),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      rafraichir()
      void client.invalidateQueries({ queryKey: ['projets'] })
      setPublier(false)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
      setPublier(false)
    },
  })

  if (fiche.isPending) return <ChargementPage compact label="Chargement…" />
  if (fiche.isError) return <ErreurRequete compact erreur={fiche.error} onRessayer={() => void fiche.refetch()} />
  const f = fiche.data ?? null
  const ouverte = STATUTS_PASSATION.includes(projet.statut.code)
  const peutPublier = (projet.permissions.piloter || projet.permissions.encadrer) && projet.statut.code === 'SOUTENU' && f?.statut.code === 'CONFIRMEE'

  return (
    <div className="flex flex-col gap-4">
      {f ? (
        <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <dt className="text-[0.8rem] font-bold text-info">État déclaré par l'équipe</dt>
            <dd className="text-sm text-fg">{f.etat_prototype.libelle}</dd>
          </div>
          <div>
            <dt className="text-[0.8rem] font-bold text-info">Statut</dt>
            <dd>
              <Badge tone={f.statut.code === 'CONFIRMEE' ? 'success' : 'info'}>{f.statut.libelle}</Badge>
            </dd>
          </div>
          {f.difficultes ? (
            <div className="sm:col-span-2">
              <dt className="text-[0.8rem] font-bold text-info">Difficultés rencontrées</dt>
              <dd className="text-sm whitespace-pre-line text-fg">{f.difficultes}</dd>
            </div>
          ) : null}
          {f.pistes_amelioration ? (
            <div className="sm:col-span-2">
              <dt className="text-[0.8rem] font-bold text-info">Pistes d'amélioration</dt>
              <dd className="text-sm whitespace-pre-line text-fg">{f.pistes_amelioration}</dd>
            </div>
          ) : null}
          {f.etat_confirme ? (
            <div className="sm:col-span-2">
              <dt className="text-[0.8rem] font-bold text-info">Confirmation de l'encadrant</dt>
              <dd className="text-sm text-fg">
                {f.etat_confirme.libelle}, confirmé par {f.confirmeur ?? 'une personne inconnue'} le {formatDateHeure(f.confirme_le)}
                {f.commentaire_enseignant ? <span className="block text-fg-muted">{f.commentaire_enseignant}</span> : null}
              </dd>
            </div>
          ) : null}
        </dl>
      ) : (
        <EmptyState
          icon={<ClipboardList aria-hidden className="size-6" />}
          title="Fiche de passation non déposée"
          description={ouverte ? "Le chef d'équipe la dépose en fin de réalisation." : 'Elle pourra être déposée une fois le projet en réalisation.'}
        />
      )}
      {projet.permissions.piloter && ouverte && f?.statut.code !== 'CONFIRMEE' ? <FormulairePassation projetId={projet.id} fiche={f} onFait={rafraichir} /> : null}
      {projet.permissions.encadrer && f?.statut.code === 'DEPOSEE' ? <ConfirmationPrototype projetId={projet.id} etat={f.etat_prototype.code} onFait={rafraichir} /> : null}
      {peutPublier ? (
        <div className="flex justify-end">
          <Button
            icon={<BookUp aria-hidden className="size-4" />}
            onClick={() => {
              setPublier(true)
            }}
          >
            Publier dans la base de connaissances
          </Button>
        </div>
      ) : null}
      <ConfirmDialog
        open={publier}
        danger={false}
        title="Publier le projet"
        confirmLabel="Publier et clôturer"
        icon={<BookUp aria-hidden className="size-4" />}
        loading={publication.isPending}
        onConfirm={() => {
          publication.mutate()
        }}
        onClose={() => {
          setPublier(false)
        }}
      >
        <p>Le projet sera clôturé et consultable par tout le département dans « Projets antérieurs ». Une équipe future pourra le reprendre.</p>
      </ConfirmDialog>
    </div>
  )
}

function FormulairePassation({
  projetId,
  fiche,
  onFait,
}: {
  projetId: string
  fiche: {
    etat_prototype: { code: string }
    difficultes: string | null
    pistes_amelioration: string | null
  } | null
  onFait: () => void
}) {
  const toast = useToast()
  const [etat, setEtat] = useState(fiche?.etat_prototype.code ?? 'FONCTIONNEL')
  const [difficultes, setDifficultes] = useState(fiche?.difficultes ?? '')
  const [pistes, setPistes] = useState(fiche?.pistes_amelioration ?? '')
  const depot = useMutation({
    mutationFn: () =>
      projetApi.deposerPassation(projetId, {
        etat_prototype: etat,
        difficultes: difficultes.trim(),
        pistes_amelioration: pistes.trim(),
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      onFait()
    },
  })
  return (
    <form
      className="flex flex-col gap-4 rounded-xl border border-border p-4"
      onSubmit={(e) => {
        e.preventDefault()
        depot.mutate()
      }}
    >
      <h3 className="font-extrabold text-fg">{fiche ? 'Mettre à jour la fiche de passation' : 'Déposer la fiche de passation'}</h3>
      {depot.isError ? <Alert tone="danger">{messageErreur(depot.error)}</Alert> : null}
      <Select
        id="passation-etat"
        label="État du prototype"
        options={ETATS_PROTOTYPE}
        value={etat}
        onChange={(e) => {
          setEtat(e.target.value)
        }}
      />
      <Textarea
        placeholder="ex. Alimentation solaire instable"
        id="passation-difficultes"
        label="Difficultés rencontrées"
        value={difficultes}
        onChange={(e) => {
          setDifficultes(e.target.value)
        }}
      />
      <Textarea
        placeholder="ex. Ajouter une batterie tampon"
        id="passation-pistes"
        label="Pistes d'amélioration pour une reprise"
        value={pistes}
        onChange={(e) => {
          setPistes(e.target.value)
        }}
      />
      <div className="flex justify-end">
        <Button type="submit" loading={depot.isPending} icon={<Save aria-hidden className="size-4" />}>
          Déposer la fiche
        </Button>
      </div>
    </form>
  )
}

function ConfirmationPrototype({ projetId, etat: etatDeclare, onFait }: { projetId: string; etat: string; onFait: () => void }) {
  const toast = useToast()
  const [etat, setEtat] = useState(etatDeclare)
  const [commentaire, setCommentaire] = useState('')
  const confirmation = useMutation({
    mutationFn: () =>
      projetApi.confirmerPrototype(projetId, {
        etat_prototype: etat,
        commentaire: commentaire.trim(),
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      onFait()
    },
  })
  return (
    <form
      className="flex flex-col gap-4 rounded-xl border border-border p-4"
      onSubmit={(e) => {
        e.preventDefault()
        confirmation.mutate()
      }}
    >
      <h3 className="font-extrabold text-fg">Confirmer l'état du prototype</h3>
      {confirmation.isError ? <Alert tone="danger">{messageErreur(confirmation.error)}</Alert> : null}
      <Select
        id="confirmation-etat"
        label="État constaté"
        options={ETATS_PROTOTYPE}
        value={etat}
        onChange={(e) => {
          setEtat(e.target.value)
        }}
      />
      <Textarea
        placeholder="ex. Capteur de pluie à recalibrer"
        id="confirmation-commentaire"
        label="Commentaire"
        value={commentaire}
        onChange={(e) => {
          setCommentaire(e.target.value)
        }}
      />
      <div className="flex justify-end">
        <Button type="submit" loading={confirmation.isPending} icon={<BadgeCheck aria-hidden className="size-4" />}>
          Confirmer
        </Button>
      </div>
    </form>
  )
}
