import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { MailPlus, Pencil, Trash2, UserCheck, UserCog, UserPlus, UserX } from 'lucide-react'
import { Badge, Bandeau, Button, Card, ConfirmDialog, IconButton, DataTable, PageHeader, Pagination, SearchInput, Select, useToast, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { useUtilisateur } from '@/features/auth/hooks'
import { formatDateCourte, NON_RENSEIGNE } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { adminApi } from '../api'
import { CompteFormModal } from '../components/CompteFormModal'
import { enOptions, useDepartementsOptions } from '../hooks'
import { PROFILS, STATUTS, tonStatut } from '../libelles'
import type { Compte } from '../types'
import { ExportMenu } from '@/features/rapports/ExportMenu'

interface ActionCompte {
  type: 'activer' | 'desactiver' | 'supprimer' | 'inviter'
  compte: Compte
}

export function UtilisateursPage() {
  const moi = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const { filtres, page, changer } = useFiltresUrl(['q', 'profil', 'statut', 'departement_id'] as const)
  const [formulaire, setFormulaire] = useState<{ ouvert: boolean; compte: Compte | null }>({ ouvert: false, compte: null })
  const [action, setAction] = useState<ActionCompte | null>(null)
  const departements = useDepartementsOptions()

  const liste = useQuery({
    queryKey: ['admin', 'comptes', filtres, page],
    queryFn: () => adminApi.comptes.lister({ ...filtres, page }),
    placeholderData: keepPreviousData,
  })
  const compteurs = useQuery({ queryKey: ['admin', 'comptes', 'compteurs'], queryFn: () => adminApi.comptes.compteurs() })

  const execution = useMutation({
    mutationFn: async ({ type, compte }: ActionCompte) => {
      switch (type) {
        case 'activer':
          await adminApi.comptes.changerStatut(compte.id, 'ACTIF')
          return `Le compte de ${compte.nom_complet} est activé.`
        case 'desactiver':
          await adminApi.comptes.changerStatut(compte.id, 'DESACTIVE')
          return `Le compte de ${compte.nom_complet} est désactivé.`
        case 'inviter':
          return (await adminApi.comptes.renvoyerInvitation(compte.id)).message ?? 'Invitation renvoyée.'
        case 'supprimer':
          await adminApi.comptes.supprimer(compte.id)
          return `Le compte de ${compte.nom_complet} est supprimé.`
      }
    },
    onSuccess: (message) => {
      toast.show(message, 'success')
      setAction(null)
      void client.invalidateQueries({ queryKey: ['admin'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  const enAttente = compteurs.data?.EN_ATTENTE_ACTIVATION ?? 0

  const colonnes: Colonne<Compte>[] = [
    {
      cle: 'nom',
      titre: 'Personne',
      rendu: (c) => (
        <div className="flex flex-col">
          <span className="font-medium">{c.nom_complet}</span>
          <span className="text-xs text-fg-muted">{c.email}</span>
        </div>
      ),
    },
    {
      cle: 'profil',
      titre: 'Profil',
      rendu: (c) => (
        <div className="flex flex-col gap-1">
          <span>{c.type_profil.libelle}</span>
          {c.est_chef_departement ? <Badge tone="primary">Chef de département</Badge> : null}
        </div>
      ),
    },
    {
      cle: 'rattachement',
      titre: 'Rattachement',
      rendu: (c) =>
        c.etudiant ? (
          c.departement ? (
            <div className="flex flex-col">
              <span>{c.departement.nom}</span>
              <span className="text-xs text-fg-muted">{[c.etudiant.filiere?.nom, c.etudiant.classe?.nom].filter(Boolean).join(' · ') || 'Filière et classe à compléter'}</span>
            </div>
          ) : (
            <span className="text-fg-muted">À compléter</span>
          )
        ) : (
          (c.departement?.nom ?? c.laboratoires?.map((l) => l.nom).join(', ') ?? c.entreprise?.raison_sociale ?? <span className="text-fg-muted">{NON_RENSEIGNE}</span>)
        ),
    },
    {
      cle: 'statut',
      titre: 'Statut',
      rendu: (c) => (
        <div className="flex flex-col items-start gap-1">
          <Badge tone={tonStatut(c.statut.code)}>{c.statut.libelle}</Badge>
          {c.invitation_expiree ? <Badge tone="danger">Invitation expirée</Badge> : c.invitation_en_cours ? <Badge tone="info">Invitation envoyée</Badge> : null}
        </div>
      ),
    },
    { cle: 'connexion', titre: 'Dernière connexion', rendu: (c) => formatDateCourte(c.derniere_connexion) },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (c) => {
        const estMoi = c.id === moi.id
        return (
          <div className="flex justify-end gap-1">
            {c.statut.code !== 'ACTIF' && !estMoi ? (
              <IconButton
                label={`Activer le compte de ${c.nom_complet}`}
                onClick={() => {
                  setAction({ type: 'activer', compte: c })
                }}
              >
                <UserCheck aria-hidden className="size-4 text-success" />
              </IconButton>
            ) : null}
            {c.invitation_en_cours ? (
              <IconButton
                label={`Renvoyer l'invitation à ${c.nom_complet}`}
                onClick={() => {
                  setAction({ type: 'inviter', compte: c })
                }}
              >
                <MailPlus aria-hidden className="size-4" />
              </IconButton>
            ) : null}
            <IconButton
              label={`Modifier le compte de ${c.nom_complet}`}
              onClick={() => {
                setFormulaire({ ouvert: true, compte: c })
              }}
            >
              <Pencil aria-hidden className="size-4" />
            </IconButton>
            {c.statut.code === 'ACTIF' && !estMoi ? (
              <IconButton
                label={`Désactiver le compte de ${c.nom_complet}`}
                onClick={() => {
                  setAction({ type: 'desactiver', compte: c })
                }}
              >
                <UserX aria-hidden className="size-4 text-warning" />
              </IconButton>
            ) : null}
            {!estMoi ? (
              <IconButton
                label={`Supprimer le compte de ${c.nom_complet}`}
                onClick={() => {
                  setAction({ type: 'supprimer', compte: c })
                }}
              >
                <Trash2 aria-hidden className="size-4 text-danger" />
              </IconButton>
            ) : null}
          </div>
        )
      },
    },
  ]

  return (
    <div className="mx-auto flex max-w-7xl flex-col gap-6">
      <PageHeader
        eyebrow="Administration"
        title="Utilisateurs"
        description="Créez les comptes, activez les inscriptions en attente et suivez les invitations."
        icon={<UserCog aria-hidden className="size-5" />}
        actions={
          <>
            <ExportMenu type="comptes" />
            <Button
              icon={<UserPlus aria-hidden className="size-4" />}
              onClick={() => {
                setFormulaire({ ouvert: true, compte: null })
              }}
            >
              Créer un compte
            </Button>
          </>
        }
      />

      {enAttente > 0 && filtres.statut !== 'EN_ATTENTE_ACTIVATION' ? (
        <Bandeau
          ton="warning"
          onClick={() => {
            changer('statut', 'EN_ATTENTE_ACTIVATION')
          }}
          icone={<UserCheck aria-hidden className="size-5 shrink-0" />}
        >
          <span>
            <strong>{enAttente}</strong> compte{enAttente > 1 ? 's attendent' : ' attend'} votre activation. Afficher la file d'attente.
          </span>
        </Bandeau>
      ) : null}

      <Card>
        <div className="grid grid-cols-1 gap-3 border-b border-border p-4 md:grid-cols-4 md:items-end">
          <SearchInput
            value={filtres.q}
            onChange={(v) => {
              changer('q', v)
            }}
            placeholder="Nom, e-mail ou INE"
            label="Rechercher un utilisateur"
          />
          <Select
            id="filtre-profil"
            label="Profil"
            placeholder="Tous les profils"
            options={PROFILS}
            value={filtres.profil}
            onChange={(e) => {
              changer('profil', e.target.value)
            }}
          />
          <Select
            id="filtre-statut"
            label="Statut"
            placeholder="Tous les statuts"
            options={STATUTS}
            value={filtres.statut}
            onChange={(e) => {
              changer('statut', e.target.value)
            }}
          />
          <Select
            id="filtre-departement"
            label="Département"
            placeholder="Tous les départements"
            options={enOptions(departements.data)}
            value={filtres.departement_id}
            onChange={(e) => {
              changer('departement_id', e.target.value)
            }}
          />
        </div>
        <DataTable
          legende="Liste des utilisateurs"
          colonnes={colonnes}
          lignes={liste.data?.data}
          cleLigne={(c) => c.id}
          chargement={liste.isPending}
          vide={{ titre: 'Aucun utilisateur ne correspond', description: 'Modifiez la recherche ou les filtres.' }}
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

      <CompteFormModal
        open={formulaire.ouvert}
        compte={formulaire.compte}
        onClose={() => {
          setFormulaire({ ouvert: false, compte: null })
        }}
      />

      {action ? (
        <ConfirmDialog
          open
          title={TITRES[action.type]}
          confirmLabel={BOUTONS[action.type]}
          danger={action.type === 'supprimer' || action.type === 'desactiver'}
          loading={execution.isPending}
          onClose={() => {
            setAction(null)
          }}
          onConfirm={() => {
            execution.mutate(action)
          }}
        >
          <p>{texteConfirmation(action)}</p>
        </ConfirmDialog>
      ) : null}
    </div>
  )
}

const TITRES = { activer: 'Activer le compte', desactiver: 'Désactiver le compte', supprimer: 'Supprimer le compte', inviter: "Renvoyer l'invitation" }
const BOUTONS = { activer: 'Activer', desactiver: 'Désactiver', supprimer: 'Supprimer', inviter: 'Renvoyer' }

function texteConfirmation({ type, compte }: ActionCompte): string {
  switch (type) {
    case 'activer':
      return `${compte.nom_complet} pourra se connecter et recevra un e-mail de confirmation.`
    case 'desactiver':
      return `${compte.nom_complet} ne pourra plus se connecter tant que le compte ne sera pas réactivé.`
    case 'inviter':
      return `Un nouvel e-mail d'invitation sera envoyé à ${compte.email} et le mot de passe provisoire sera de nouveau valable 7 jours.`
    case 'supprimer':
      return `Le compte de ${compte.nom_complet} sera supprimé. Son historique reste visible dans le journal d'audit.`
  }
}
