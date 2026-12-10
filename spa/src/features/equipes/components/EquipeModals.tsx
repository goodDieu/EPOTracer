import { useState } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Search, UserPlus, UsersRound } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { Alert, Avatar, Button, Input, Modal, Select, Spinner, useToast } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import { cn } from '@/lib/cn'
import { equipesApi } from '../api'
import type { Equipe } from '../types'

const schema = z.object({
  nom: z.string().trim().min(2, 'Le nom doit contenir au moins 2 caractères.').max(150),
  type_projet: z.enum(['PFA', 'PFE'], { error: () => 'Choisissez le type de projet.' }),
})
type Valeurs = z.infer<typeof schema>

/** Création (ou renommage) d'une équipe. */
export function EquipeFormModal({ open, equipe, onClose }: { open: boolean; equipe: Equipe | null; onClose: () => void }) {
  return open ? <Formulaire key={equipe?.id ?? 'nouvelle'} equipe={equipe} onClose={onClose} /> : null
}

function Formulaire({ equipe, onClose }: { equipe: Equipe | null; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<Valeurs>({
    resolver: zodResolver(schema),
    defaultValues: { nom: equipe?.nom ?? '', type_projet: equipe?.type_projet.code ?? 'PFA' },
  })
  const enregistrement = useMutation({
    mutationFn: async (v: Valeurs) => {
      if (equipe) {
        await equipesApi.renommer(equipe.id, v.nom)
        return 'Équipe renommée.'
      }
      return (await equipesApi.creer(v.nom, v.type_projet)).message ?? 'Équipe créée.'
    },
    onSuccess: (message) => {
      toast.show(message, 'success')
      void client.invalidateQueries({ queryKey: ['equipes'] })
      void client.invalidateQueries({ queryKey: ['tableau-de-bord'] })
      onClose()
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['nom', 'type_projet'])
    },
  })

  return (
    <Modal
      open
      title={equipe ? `Renommer l'équipe ${equipe.nom}` : 'Créer une équipe'}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" form="formulaire-equipe" loading={enregistrement.isPending} icon={<UsersRound aria-hidden className="size-4" />}>
            {equipe ? 'Renommer' : "Créer l'équipe"}
          </Button>
        </>
      }
    >
      <form
        id="formulaire-equipe"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          enregistrement.mutate(v)
        })}
      >
        {enregistrement.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
        <Input id="nom-equipe" label="Nom de l'équipe" placeholder="Les Bâtisseurs" hint="Unique dans votre département pour l'année en cours." error={errors.nom?.message} {...register('nom')} />
        {!equipe ? (
          <>
            <Select
              id="type-projet"
              label="Type de projet"
              options={[
                { value: 'PFA', label: "Projet de fin d'année (PFA)" },
                { value: 'PFE', label: "Projet de fin d'études (PFE)" },
              ]}
              error={errors.type_projet?.message}
              {...register('type_projet')}
            />
            <Alert tone="info">Vous serez le chef de l'équipe. Vous pourrez inviter les camarades de votre classe et transmettre ce rôle à un autre membre.</Alert>
          </>
        ) : null}
      </form>
    </Modal>
  )
}

/** Recherche d'un camarade de classe et envoi de l'invitation. */
export function InviterModal({ equipe, onClose }: { equipe: Equipe | null; onClose: () => void }) {
  return equipe ? <Invitation key={equipe.id} equipe={equipe} onClose={onClose} /> : null
}

function Invitation({ equipe, onClose }: { equipe: Equipe; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [q, setQ] = useState('')
  const [choisi, setChoisi] = useState<string | null>(null)
  const invitables = useQuery({ queryKey: ['equipes', equipe.id, 'invitables', q], queryFn: () => equipesApi.invitables(equipe.id, q) })
  const invitation = useMutation({
    mutationFn: (id: string) => equipesApi.inviter(equipe.id, id),
    onSuccess: (r) => {
      toast.show(r.message ?? 'Invitation envoyée.', 'success')
      void client.invalidateQueries({ queryKey: ['equipes'] })
      onClose()
    },
  })

  return (
    <Modal
      open
      title={`Inviter dans l'équipe ${equipe.nom}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            disabled={!choisi}
            loading={invitation.isPending}
            icon={<UserPlus aria-hidden className="size-4" />}
            onClick={() => {
              if (choisi) invitation.mutate(choisi)
            }}
          >
            Envoyer l'invitation
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="text-[0.86rem] text-fg-muted">
          Camarades de {equipe.classe?.nom ?? 'votre classe'} sans équipe. {equipe.places_restantes} place{equipe.places_restantes > 1 ? 's' : ''} restante
          {equipe.places_restantes > 1 ? 's' : ''}.
        </p>
        {invitation.isError ? <Alert tone="danger">{messageErreur(invitation.error)}</Alert> : null}
        <Input
          id="recherche-camarade"
          label="Rechercher"
          placeholder="Nom ou prénom"
          icon={<Search aria-hidden className="size-4" />}
          value={q}
          onChange={(e) => {
            setQ(e.target.value)
          }}
        />
        <div role="listbox" aria-label="Camarades invitables" className="flex max-h-72 flex-col gap-1 overflow-y-auto">
          {invitables.isPending ? <Spinner label="Recherche…" /> : null}
          {invitables.data?.length === 0 ? <p className="py-4 text-center text-[0.86rem] text-fg-subtle">Aucun camarade disponible.</p> : null}
          {invitables.data?.map((p) => {
            const [prenom = '', ...reste] = p.libelle.split(' ')
            return (
              <button
                key={p.id}
                type="button"
                role="option"
                aria-selected={choisi === p.id}
                onClick={() => {
                  setChoisi(p.id)
                }}
                className={cn(
                  'flex items-center gap-2.5 rounded-lg border px-2.5 py-2 text-left text-[0.88rem] font-semibold',
                  choisi === p.id ? 'border-forest bg-forest-soft text-forest-deep' : 'border-transparent text-fg hover:bg-surface-muted',
                )}
              >
                <Avatar prenom={prenom} nom={reste.join(' ')} taille="sm" />
                <span className="flex-1">{p.libelle}</span>
                {choisi === p.id ? <Check aria-hidden className="size-4 text-forest" /> : null}
              </button>
            )
          })}
        </div>
      </div>
    </Modal>
  )
}
