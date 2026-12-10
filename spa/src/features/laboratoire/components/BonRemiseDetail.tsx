import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { BadgeCheck, CheckCircle2, CircleX, HandCoins, PackageCheck, PenLine, Replace, Signature } from 'lucide-react'
import { Alert, Badge, Button, Input, Modal, Select, Textarea, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure, formatFcfa } from '@/lib/format'
import { remisesApi } from '../api'
import { TON_LIGNE_REMISE, TYPES_PIECE } from '../statut'
import type { BonRemise, LigneRemise } from '../types'

type Action = { type: 'manquante' | 'alternative' | 'achat'; ligne: LigneRemise } | { type: 'accuser' } | null

/** Bon de remise : vérification par le laboratoire, alternatives, achats personnels, accusés et confirmation par l'équipe. */
export function BonRemiseDetail({ bon }: { bon: BonRemise }) {
  const toast = useToast()
  const client = useQueryClient()
  const [action, setAction] = useState<Action>(null)
  const rafraichir = (message: string) => {
    toast.show(message, 'success')
    void client.invalidateQueries({ queryKey: ['remises'] })
    void client.invalidateQueries({ queryKey: ['materiel'] })
    void client.invalidateQueries({ queryKey: ['projet'] })
    setAction(null)
  }
  const mutation = useMutation({
    mutationFn: (f: () => Promise<{ message: string }>) => f(),
    onSuccess: (r) => {
      rafraichir(r.message)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const restantes = bon.lignes.filter((l) => l.statut.code === 'A_VERIFIER').length

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2 text-sm text-fg-muted">
        <Badge tone={bon.statut.code === 'CONFIRME' ? 'success' : 'info'}>{bon.statut.libelle}</Badge>
        <span>
          {bon.laboratoire} · préparé le {formatDateHeure(bon.date)}
          {bon.responsable ? ` par ${bon.responsable}` : ''}
          {bon.confirme_le ? ` · confirmé le ${formatDateHeure(bon.confirme_le)}` : ''}
        </span>
      </div>
      <ul className="flex flex-col divide-y divide-border rounded-xl border border-border">
        {bon.lignes.map((l) => (
          <li key={l.id} className="flex flex-col gap-2 px-4 py-3">
            <div className="flex flex-wrap items-center gap-3">
              <div className="flex min-w-0 flex-1 flex-col">
                <span className="font-bold text-fg">{l.designation}</span>
                <span className="text-xs text-fg-subtle">
                  {l.identifiant ? `${l.identifiant} · ` : ''}
                  {l.quantite_attendue > 1 ? `${l.quantite_attendue} unités · ` : ''}
                  {l.origine === 'Achat' ? 'acheté pour le projet' : 'issu du stock'}
                </span>
                {l.commentaire ? <span className="text-xs text-fg-muted">{l.commentaire}</span> : null}
              </div>
              <Badge tone={TON_LIGNE_REMISE[l.statut.code]}>{l.statut.libelle}</Badge>
              {l.verifier ? (
                <>
                  <Button
                    size="sm"
                    icon={<CheckCircle2 aria-hidden className="size-4" />}
                    loading={mutation.isPending}
                    onClick={() => {
                      mutation.mutate(() => remisesApi.verifier(l.id, 'REMISE', l.quantite_attendue, ''))
                    }}
                  >
                    Remis
                  </Button>
                  <Button
                    size="sm"
                    variant="secondary"
                    icon={<CircleX aria-hidden className="size-4" />}
                    onClick={() => {
                      setAction({ type: 'manquante', ligne: l })
                    }}
                  >
                    Manquant
                  </Button>
                </>
              ) : null}
              {l.proposer ? (
                <Button
                  size="sm"
                  variant="secondary"
                  icon={<Replace aria-hidden className="size-4" />}
                  onClick={() => {
                    setAction({ type: 'alternative', ligne: l })
                  }}
                >
                  Proposer une alternative
                </Button>
              ) : null}
              {l.achat_personnel ? (
                <Button
                  size="sm"
                  variant="secondary"
                  icon={<HandCoins aria-hidden className="size-4" />}
                  onClick={() => {
                    setAction({ type: 'achat', ligne: l })
                  }}
                >
                  Je l'achète moi-même
                </Button>
              ) : null}
            </div>
            {l.alternatives.map((a) => (
              <div key={a.id} className="ml-4 flex flex-wrap items-center gap-2 rounded-lg bg-surface-muted px-3 py-2 text-[0.84rem]">
                <Replace aria-hidden className="size-4 text-fg-muted" />
                <span className="flex-1 text-fg">
                  Alternative : {a.description}
                  {a.modele ? ` (${a.modele})` : ''}
                  {a.prix_estime !== null ? ` · ${formatFcfa(a.prix_estime)}` : ''}
                </span>
                <Badge tone={a.statut.code === 'ACCEPTEE' ? 'success' : a.statut.code === 'REFUSEE' ? 'danger' : 'info'}>{a.statut.libelle}</Badge>
                {a.repondre ? (
                  <>
                    <Button
                      size="sm"
                      onClick={() => {
                        mutation.mutate(() => remisesApi.repondre(a.id, 'ACCEPTEE'))
                      }}
                    >
                      Accepter
                    </Button>
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => {
                        mutation.mutate(() => remisesApi.repondre(a.id, 'REFUSEE'))
                      }}
                    >
                      Refuser
                    </Button>
                  </>
                ) : null}
              </div>
            ))}
          </li>
        ))}
      </ul>

      <section aria-label="Accusés de réception" className="flex flex-col gap-2">
        <h3 className="flex items-center gap-2 text-sm font-extrabold text-fg">
          <Signature aria-hidden className="size-4 text-forest" />
          Accusés de réception
        </h3>
        <ul className="flex flex-wrap gap-2">
          {bon.membres.map((m) => (
            <li key={m.id}>
              <Badge tone={m.a_signe ? 'success' : 'neutral'} icon={m.a_signe ? <BadgeCheck aria-hidden className="size-3.5" /> : undefined}>
                {m.nom_complet}
                {m.a_signe ? '' : ' · en attente'}
              </Badge>
            </li>
          ))}
        </ul>
      </section>

      {bon.statut.code === 'EN_COURS' ? (
        <div className="flex flex-wrap items-center justify-end gap-2">
          {restantes ? <p className="mr-auto text-xs text-fg-subtle">{restantes} ligne(s) à vérifier par le laboratoire.</p> : null}
          {bon.permissions.accuser ? (
            <Button
              variant="secondary"
              icon={<PenLine aria-hidden className="size-4" />}
              onClick={() => {
                setAction({ type: 'accuser' })
              }}
            >
              {bon.permissions.deja_signe ? 'Mettre à jour mon accusé' : 'Accuser réception'}
            </Button>
          ) : null}
          {bon.permissions.confirmer ? (
            <Button
              icon={<PackageCheck aria-hidden className="size-4" />}
              loading={mutation.isPending}
              onClick={() => {
                mutation.mutate(() => remisesApi.confirmer(bon.id))
              }}
            >
              Confirmer la remise
            </Button>
          ) : null}
        </div>
      ) : null}

      {action && action.type !== 'accuser' ? (
        <ActionLigne
          action={action}
          onClose={() => {
            setAction(null)
          }}
          onFait={rafraichir}
        />
      ) : null}
      {action?.type === 'accuser' ? (
        <AccuseModal
          bon={bon}
          onClose={() => {
            setAction(null)
          }}
          onFait={rafraichir}
        />
      ) : null}
    </div>
  )
}

function ActionLigne({ action, onClose, onFait }: { action: { type: 'manquante' | 'alternative' | 'achat'; ligne: LigneRemise }; onClose: () => void; onFait: (m: string) => void }) {
  const [texte, setTexte] = useState(action.type === 'achat' ? action.ligne.designation : '')
  const [prix, setPrix] = useState('')
  const [tente, setTente] = useState(false)
  const envoi = useMutation({
    mutationFn: () => {
      const l = action.ligne
      if (action.type === 'manquante') return remisesApi.verifier(l.id, 'MANQUANTE', 0, texte.trim())
      if (action.type === 'alternative') return remisesApi.proposer(l.id, { description: texte.trim(), ...(prix ? { prix_estime: Number(prix) } : {}) })
      return remisesApi.achatPersonnel(l.id, texte.trim(), Number(prix))
    },
    onSuccess: (r) => {
      onFait(r.message)
    },
  })
  const titres = { manquante: 'Déclarer la ligne manquante', alternative: 'Proposer une alternative', achat: 'Déclarer un achat personnel' }
  const prixRequis = action.type === 'achat'
  const valide = (action.type === 'manquante' || texte.trim().length >= 2) && (!prixRequis || (prix !== '' && Number(prix) >= 0))

  return (
    <Modal
      open
      title={`${titres[action.type]} — ${action.ligne.designation}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={envoi.isPending}
            onClick={() => {
              setTente(true)
              if (valide) envoi.mutate()
            }}
          >
            Enregistrer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        {action.type === 'achat' ? <p className="text-sm text-fg-muted">L'article reste votre propriété ; il sera suivi avec le projet et vous sera rendu à la restitution.</p> : null}
        <Textarea
          placeholder="ex. Capteur équivalent disponible au laboratoire"
          id="action-texte"
          label={action.type === 'manquante' ? 'Commentaire (facultatif)' : action.type === 'alternative' ? 'Alternative proposée' : 'Article acheté'}
          value={texte}
          onChange={(e) => {
            setTexte(e.target.value)
          }}
          error={tente && action.type !== 'manquante' && texte.trim().length < 2 ? 'Décrivez l’article.' : undefined}
        />
        {action.type !== 'manquante' ? (
          <Input
            placeholder="ex. 14000"
            id="action-prix"
            type="number"
            min={0}
            label={prixRequis ? 'Prix payé (FCFA)' : 'Prix estimé (FCFA, facultatif)'}
            value={prix}
            onChange={(e) => {
              setPrix(e.target.value)
            }}
            error={tente && prixRequis && prix === '' ? 'Indiquez le prix payé.' : undefined}
          />
        ) : null}
      </div>
    </Modal>
  )
}

function AccuseModal({ bon, onClose, onFait }: { bon: BonRemise; onClose: () => void; onFait: (m: string) => void }) {
  const [piece, setPiece] = useState('CARTE_ETUDIANT')
  const [reference, setReference] = useState('')
  const envoi = useMutation({
    mutationFn: () => remisesApi.accuser(bon.id, piece, reference.trim()),
    onSuccess: (r) => {
      onFait(r.message)
    },
  })
  return (
    <Modal
      open
      title="Accuser réception du matériel"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={envoi.isPending}
            icon={<Signature aria-hidden className="size-4" />}
            onClick={() => {
              envoi.mutate()
            }}
          >
            Je confirme avoir reçu le matériel
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <p className="text-sm text-fg-muted">Présentez une pièce au responsable du laboratoire. Le matériel remis est sous la responsabilité de l'équipe jusqu'à sa restitution.</p>
        <Select
          id="accuse-piece"
          label="Pièce présentée"
          options={TYPES_PIECE}
          value={piece}
          onChange={(e) => {
            setPiece(e.target.value)
          }}
        />
        <Input
          placeholder="ex. B1234567"
          id="accuse-reference"
          label="Numéro de la pièce (facultatif)"
          value={reference}
          onChange={(e) => {
            setReference(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}
