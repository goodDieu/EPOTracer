import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Mail, Plus, UsersRound, X } from 'lucide-react'
import { Alert, Button, Card, ConfirmDialog, EmptyState, PageHeader, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateCourte } from '@/lib/format'
import { equipesApi } from '../api'
import { EquipeCard, type ActionEquipe } from '../components/EquipeCard'
import { EquipeFormModal, InviterModal } from '../components/EquipeModals'
import { grilleEquipes } from '../grille'
import type { Equipe } from '../types'

/** Espace équipe de l'étudiant : ses équipes en cartes et les invitations reçues. */
export function MesEquipesPage() {
  const toast = useToast()
  const client = useQueryClient()
  const [formulaire, setFormulaire] = useState<{ ouvert: boolean; equipe: Equipe | null }>({ ouvert: false, equipe: null })
  const [aInviter, setAInviter] = useState<Equipe | null>(null)
  const [aConfirmer, setAConfirmer] = useState<ActionEquipe | null>(null)

  const donnees = useQuery({ queryKey: ['equipes', 'miennes'], queryFn: () => equipesApi.mesEquipesEtCreation() })
  const equipes = { ...donnees, data: donnees.data?.equipes }
  const creation = donnees.data?.creation
  const invitations = useQuery({ queryKey: ['equipes', 'invitations'], queryFn: () => equipesApi.invitations() })

  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['equipes'] })
    void client.invalidateQueries({ queryKey: ['tableau-de-bord'] })
    void client.invalidateQueries({ queryKey: ['notifications'] })
  }

  const reponse = useMutation({
    mutationFn: ({ id, accepter }: { id: string; accepter: boolean }) => equipesApi.repondre(id, accepter),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      rafraichir()
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  const execution = useMutation({
    mutationFn: async (action: ActionEquipe): Promise<string> => {
      switch (action.type) {
        case 'dissoudre':
          await equipesApi.dissoudre(action.equipe.id)
          return `L'équipe ${action.equipe.nom} est dissoute.`
        case 'quitter':
          await equipesApi.quitter(action.equipe.id)
          return `Vous avez quitté l'équipe ${action.equipe.nom}.`
        case 'chef':
          await equipesApi.designerChef(action.equipe.id, action.membre.id)
          return `${action.membre.nom_complet} est maintenant chef de l'équipe.`
        case 'retirer':
          await equipesApi.retirer(action.equipe.id, action.membre.id)
          return `${action.membre.nom_complet} ne fait plus partie de l'équipe.`
        case 'annuler':
          await equipesApi.annulerInvitation(action.equipe.id, action.invitation.id)
          return `Invitation de ${action.invitation.nom_complet} annulée.`
        default:
          return ''
      }
    },
    onSuccess: (message) => {
      toast.show(message, 'success')
      setAConfirmer(null)
      rafraichir()
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
      setAConfirmer(null)
    },
  })

  const agir = (action: ActionEquipe) => {
    if (action.type === 'inviter') setAInviter(action.equipe)
    else if (action.type === 'renommer') setFormulaire({ ouvert: true, equipe: action.equipe })
    else setAConfirmer(action)
  }

  const liste = equipes.data ?? []
  const recues = invitations.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace étudiant"
        title="Mes équipes"
        description="Formez votre équipe avec les camarades de votre classe. Le chef d'équipe invite, retire et peut transmettre son rôle."
        icon={<UsersRound aria-hidden className="size-5" />}
        actions={
          creation?.possible ? (
            <Button
              icon={<Plus aria-hidden className="size-4" />}
              onClick={() => {
                setFormulaire({ ouvert: true, equipe: null })
              }}
            >
              Créer une équipe
            </Button>
          ) : undefined
        }
      />

      {recues.length > 0 ? (
        <section aria-label="Invitations reçues" className="flex flex-col gap-3">
          <h2 className="text-xs font-extrabold tracking-[0.08em] text-fg-subtle uppercase">Invitations reçues</h2>
          <div className={recues.length > 1 ? 'grid grid-cols-1 gap-3 lg:grid-cols-2' : 'grid grid-cols-1 gap-3'}>
            {recues.map((i) => (
              <Card key={i.id} className="apparition flex flex-col gap-3 border-amber-soft p-4 sm:flex-row sm:items-center">
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-soft text-warning">
                  <Mail aria-hidden className="size-5" />
                </span>
                <div className="flex min-w-0 flex-1 flex-col">
                  <p className="text-[0.92rem] font-bold text-fg">
                    {i.invite_par ?? 'Un camarade'} vous invite dans « {i.equipe.nom} »
                  </p>
                  <p className="text-xs text-fg-subtle">
                    {i.equipe.type_projet} · {i.equipe.membres.join(', ')} · reçue le {formatDateCourte(i.envoyee_le)}
                  </p>
                </div>
                <div className="flex gap-2">
                  <Button
                    size="sm"
                    variant="secondary"
                    icon={<X aria-hidden className="size-4" />}
                    disabled={reponse.isPending}
                    onClick={() => {
                      reponse.mutate({ id: i.id, accepter: false })
                    }}
                  >
                    Refuser
                  </Button>
                  <Button
                    size="sm"
                    icon={<Check aria-hidden className="size-4" />}
                    disabled={reponse.isPending}
                    onClick={() => {
                      reponse.mutate({ id: i.id, accepter: true })
                    }}
                  >
                    Rejoindre
                  </Button>
                </div>
              </Card>
            ))}
          </div>
        </section>
      ) : null}

      {equipes.isPending ? (
        <ChargementPage label="Chargement des équipes…" />
      ) : equipes.isError ? (
        <ErreurRequete erreur={equipes.error} onRessayer={() => void equipes.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState
            icon={<UsersRound aria-hidden className="size-6" />}
            title="Vous n'avez pas encore d'équipe"
            description={
              creation?.possible
                ? recues.length
                  ? 'Acceptez une invitation ci-dessus ou créez votre propre équipe.'
                  : 'Créez votre équipe puis invitez vos camarades, ou attendez leur invitation.'
                : (creation?.raison ?? '')
            }
            action={
              creation?.possible ? (
                <Button
                  icon={<Plus aria-hidden className="size-4" />}
                  onClick={() => {
                    setFormulaire({ ouvert: true, equipe: null })
                  }}
                >
                  Créer une équipe
                </Button>
              ) : undefined
            }
          />
        </Card>
      ) : (
        <>
          {creation && !creation.possible && liste.every((e) => e.annee !== creation.annee) ? <Alert tone="info">{creation.raison}</Alert> : null}
          {creation?.possible ? (
            <Alert tone="info" title={`Nouvelle année ${creation.annee ?? ''}`}>
              Vos équipes précédentes appartiennent à une année clôturée : vous pouvez former une nouvelle équipe pour cette année avec le bouton « Créer une équipe ».
            </Alert>
          ) : null}
          <div className={grilleEquipes(liste.length)}>
            {liste.map((e) => (
              <EquipeCard key={e.id} equipe={e} large={liste.length === 1} onAction={agir} lectureSeule={creation !== undefined && e.annee !== creation.annee} />
            ))}
          </div>
        </>
      )}

      <EquipeFormModal
        open={formulaire.ouvert}
        equipe={formulaire.equipe}
        onClose={() => {
          setFormulaire({ ouvert: false, equipe: null })
        }}
      />
      <InviterModal
        equipe={aInviter}
        onClose={() => {
          setAInviter(null)
        }}
      />
      {aConfirmer ? (
        <ConfirmDialog
          open
          title={TITRES[aConfirmer.type]}
          confirmLabel={BOUTONS[aConfirmer.type]}
          danger={aConfirmer.type !== 'chef'}
          loading={execution.isPending}
          onClose={() => {
            setAConfirmer(null)
          }}
          onConfirm={() => {
            execution.mutate(aConfirmer)
          }}
        >
          <p>{texte(aConfirmer)}</p>
        </ConfirmDialog>
      ) : null}
    </div>
  )
}

const TITRES: Record<ActionEquipe['type'], string> = {
  inviter: '',
  renommer: '',
  dissoudre: "Dissoudre l'équipe",
  quitter: "Quitter l'équipe",
  chef: "Transmettre le rôle de chef d'équipe",
  retirer: "Retirer un membre de l'équipe",
  annuler: "Annuler l'invitation",
}

const BOUTONS: Record<ActionEquipe['type'], string> = {
  inviter: '',
  renommer: '',
  dissoudre: 'Dissoudre',
  quitter: 'Quitter',
  chef: 'Transmettre',
  retirer: 'Retirer',
  annuler: "Annuler l'invitation",
}

function texte(action: ActionEquipe): string {
  switch (action.type) {
    case 'dissoudre':
      return `L'équipe ${action.equipe.nom} sera dissoute : ses membres seront libres de rejoindre une autre équipe et les invitations en attente seront annulées.`
    case 'quitter':
      return `Vous ne ferez plus partie de l'équipe ${action.equipe.nom}.`
    case 'chef':
      return `${action.membre.nom_complet} deviendra chef de l'équipe ${action.equipe.nom}. Vous resterez membre, sans pouvoir gérer l'équipe.`
    case 'retirer':
      return `${action.membre.nom_complet} sera retiré(e) de l'équipe ${action.equipe.nom} et prévenu(e) par une notification.`
    case 'annuler':
      return `L'invitation envoyée à ${action.invitation.nom_complet} sera annulée.`
    default:
      return ''
  }
}
