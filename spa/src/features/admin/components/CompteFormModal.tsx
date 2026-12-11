import { useEffect } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Mail, Phone, Save, UserPlus } from 'lucide-react'
import { useForm, useWatch } from 'react-hook-form'
import { z } from 'zod'
import { Alert, Button, Input, Modal, PasswordInput, Select, useToast } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import type { TypeProfil } from '@/features/auth/types'
import { ApiError } from '@/lib/api'
import { adminApi } from '../api'
import { enOptions, useDepartementsOptions, useLaboratoiresOptions } from '../hooks'
import { PROFILS } from '../libelles'
import type { Compte } from '../types'
import { ChampsRattachement } from './ChampsRattachement'

const schema = z
  .object({
    type_profil: z.enum(['ETUDIANT', 'ENSEIGNANT', 'ADMINISTRATEUR', 'CSAF', 'RESPONSABLE_LABORATOIRE', 'ENTREPRISE']),
    prenom: z.string().trim().min(1, 'Saisissez le prénom.').max(100),
    nom: z.string().trim().min(1, 'Saisissez le nom.').max(100),
    email: z.string().trim().min(1, "Saisissez l'adresse e-mail.").pipe(z.email('Adresse e-mail invalide.')),
    telephone: z.string().trim().max(30),
    departement_id: z.string(),
    filiere_id: z.string(),
    classe_id: z.string(),
    ine: z.string().trim().toUpperCase(),
    grade: z.string().trim().max(60),
    specialite: z.string().trim().max(120),
    fonction: z.string().trim().max(100),
    laboratoire_ids: z.array(z.string()),
    password: z.string(),
  })
  .superRefine((v, ctx) => {
    // Enseignant : département obligatoire. Étudiant : rattachement facultatif (complété plus tard dans son profil).
    if (v.type_profil === 'ENSEIGNANT' && !v.departement_id) {
      ctx.addIssue({ code: 'custom', path: ['departement_id'], message: 'Choisissez le département.' })
    }
    if (v.type_profil === 'ETUDIANT' && !/^[A-Z0-9]{6,30}$/.test(v.ine)) {
      ctx.addIssue({ code: 'custom', path: ['ine'], message: "Saisissez l'INE (lettres et chiffres, 6 à 30 caractères)." })
    }
  })

type Valeurs = z.infer<typeof schema>

interface CompteFormModalProps {
  open: boolean
  compte: Compte | null
  onClose: () => void
}

const vide: Valeurs = {
  type_profil: 'ENSEIGNANT',
  prenom: '',
  nom: '',
  email: '',
  telephone: '',
  departement_id: '',
  filiere_id: '',
  classe_id: '',
  ine: '',
  grade: '',
  specialite: '',
  fonction: '',
  laboratoire_ids: [],
  password: '',
}

function valeursDe(compte: Compte): Valeurs {
  return {
    ...vide,
    type_profil: compte.type_profil.code,
    prenom: compte.prenom,
    nom: compte.nom,
    email: compte.email,
    telephone: compte.telephone ?? '',
    departement_id: compte.departement?.id ?? '',
    filiere_id: compte.etudiant?.filiere?.id ?? '',
    classe_id: compte.etudiant?.classe?.id ?? '',
    ine: compte.etudiant?.ine ?? '',
    grade: compte.enseignant?.grade ?? '',
    specialite: compte.enseignant?.specialite ?? '',
    laboratoire_ids: compte.laboratoires?.map((l) => l.id) ?? [],
  }
}

/** Création ou modification d'un compte, avec les champs propres au profil choisi. */
export function CompteFormModal({ open, compte, onClose }: CompteFormModalProps) {
  const client = useQueryClient()
  const toast = useToast()
  const edition = compte !== null
  const {
    register,
    handleSubmit,
    reset,
    setError,
    control,
    setValue,
    formState: { errors },
  } = useForm<Valeurs>({ resolver: zodResolver(schema), defaultValues: vide })

  useEffect(() => {
    if (open) reset(compte ? valeursDe(compte) : vide)
  }, [open, compte, reset])

  const profil: TypeProfil = useWatch({ control, name: 'type_profil' })
  const [departementId, filiereId, classeId] = useWatch({ control, name: ['departement_id', 'filiere_id', 'classe_id'] })
  const laboratoiresChoisis = useWatch({ control, name: 'laboratoire_ids' })
  const departements = useDepartementsOptions()
  const laboratoires = useLaboratoiresOptions()

  const enregistrement = useMutation({
    mutationFn: async (v: Valeurs) => {
      const donnees: Record<string, unknown> = {
        prenom: v.prenom,
        nom: v.nom,
        email: v.email,
        telephone: v.telephone || null,
      }
      if (v.type_profil === 'ENSEIGNANT') Object.assign(donnees, { departement_id: v.departement_id, grade: v.grade || null, specialite: v.specialite || null })
      if (v.type_profil === 'ETUDIANT') Object.assign(donnees, { departement_id: v.departement_id || null, filiere_id: v.filiere_id || null, classe_id: v.classe_id || null, ine: v.ine })
      if (v.type_profil === 'RESPONSABLE_LABORATOIRE') donnees.laboratoire_ids = v.laboratoire_ids
      if (v.type_profil === 'ADMINISTRATEUR') donnees.fonction = v.fonction || null

      if (edition) {
        await adminApi.comptes.modifier(compte.id, donnees)
        return 'Compte mis à jour.'
      }
      const reponse = await adminApi.comptes.creer({ ...donnees, type_profil: v.type_profil, password: v.password || null })
      return reponse.message ?? 'Compte créé.'
    },
    onSuccess: (message) => {
      toast.show(message, 'success')
      void client.invalidateQueries({ queryKey: ['admin', 'comptes'] })
      void client.invalidateQueries({ queryKey: ['admin', 'tableau-de-bord'] })
      onClose()
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['prenom', 'nom', 'email', 'telephone', 'departement_id', 'filiere_id', 'classe_id', 'ine', 'password', 'laboratoire_ids'])
    },
  })

  const erreurGenerale = enregistrement.isError && !(enregistrement.error instanceof ApiError && enregistrement.error.code === 'VALIDATION') ? messageErreur(enregistrement.error) : null

  return (
    <Modal
      open={open}
      size="lg"
      title={edition ? `Modifier le compte de ${compte.nom_complet}` : 'Créer un compte'}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" form="formulaire-compte" loading={enregistrement.isPending} icon={edition ? <Save aria-hidden className="size-4" /> : <UserPlus aria-hidden className="size-4" />}>
            {edition ? 'Enregistrer' : 'Créer et inviter'}
          </Button>
        </>
      }
    >
      <form
        id="formulaire-compte"
        noValidate
        className="grid grid-cols-1 gap-4 sm:grid-cols-2"
        onSubmit={handleSubmit((v) => {
          enregistrement.mutate(v)
        })}
      >
        {erreurGenerale ? (
          <div className="sm:col-span-2">
            <Alert tone="danger">{erreurGenerale}</Alert>
          </div>
        ) : null}

        {!edition ? (
          <div className="sm:col-span-2">
            <Select id="type_profil" label="Profil" options={PROFILS} {...register('type_profil')} />
          </div>
        ) : null}

        <Input placeholder="ex. Aminata" id="prenom" label="Prénom" autoComplete="off" error={errors.prenom?.message} {...register('prenom')} />
        <Input placeholder="ex. Sawadogo" id="nom" label="Nom" autoComplete="off" error={errors.nom?.message} {...register('nom')} />
        <Input placeholder="prenom.nom@exemple.bf" id="email" type="email" label="Adresse e-mail" icon={<Mail aria-hidden className="size-4" />} error={errors.email?.message} {...register('email')} />
        <Input
          placeholder="ex. +226 70 12 34 56"
          id="telephone"
          type="tel"
          label="Téléphone (facultatif)"
          icon={<Phone aria-hidden className="size-4" />}
          error={errors.telephone?.message}
          {...register('telephone')}
        />

        {profil === 'ENSEIGNANT' ? (
          <Select
            id="departement_id"
            label="Département"
            placeholder="Choisir un département"
            options={enOptions(departements.data)}
            error={errors.departement_id?.message}
            {...register('departement_id')}
          />
        ) : null}

        {profil === 'ENSEIGNANT' ? (
          <>
            <Input id="grade" label="Grade (facultatif)" placeholder="Maître-assistant" error={errors.grade?.message} {...register('grade')} />
            <Input placeholder="ex. Génie logiciel" id="specialite" label="Spécialité (facultatif)" error={errors.specialite?.message} {...register('specialite')} />
          </>
        ) : null}

        {profil === 'ETUDIANT' ? (
          <>
            <Input id="ine" label="INE" placeholder="N01234520231" hint="Identifiant national de l'étudiant." error={errors.ine?.message} {...register('ine')} />
            <div className="sm:col-span-2">
              <Alert tone="info">
                Département, filière puis classe : facultatifs ici, l'étudiant pourra les compléter dans son profil. Tant que sa classe n'est pas fixée, il ne peut pas créer d'équipe.
              </Alert>
            </div>
            <ChampsRattachement
              valeur={{ departement_id: departementId, filiere_id: filiereId, classe_id: classeId }}
              erreurs={{ departement_id: errors.departement_id?.message, filiere_id: errors.filiere_id?.message, classe_id: errors.classe_id?.message }}
              onChange={(r) => {
                setValue('departement_id', r.departement_id)
                setValue('filiere_id', r.filiere_id)
                setValue('classe_id', r.classe_id)
              }}
            />
          </>
        ) : null}

        {profil === 'ADMINISTRATEUR' ? <Input id="fonction" label="Fonction (facultatif)" placeholder="Service de la scolarité" error={errors.fonction?.message} {...register('fonction')} /> : null}

        {profil === 'RESPONSABLE_LABORATOIRE' ? (
          <fieldset className="flex flex-col gap-2 sm:col-span-2">
            <legend className="mb-1 text-sm font-medium text-fg">Laboratoires dont il a la charge</legend>
            {(laboratoires.data ?? []).length === 0 ? <p className="text-sm text-fg-muted">Aucun laboratoire créé pour l'instant.</p> : null}
            {(laboratoires.data ?? []).map((l) => (
              <label key={l.id} className="flex items-center gap-2 text-sm text-fg">
                <input
                  type="checkbox"
                  className="size-4 accent-[var(--forest)]"
                  checked={laboratoiresChoisis.includes(l.id)}
                  onChange={(e) => {
                    setValue('laboratoire_ids', e.target.checked ? [...laboratoiresChoisis, l.id] : laboratoiresChoisis.filter((id) => id !== l.id))
                  }}
                />
                {l.libelle}
              </label>
            ))}
          </fieldset>
        ) : null}

        {!edition ? (
          <div className="flex flex-col gap-3 sm:col-span-2">
            <PasswordInput
              placeholder="12 caractères minimum"
              id="password"
              autoComplete="new-password"
              label="Mot de passe provisoire (facultatif)"
              hint="Laissez vide pour utiliser votre mot de passe par défaut. Il ne figure jamais dans l'e-mail d'invitation."
              error={errors.password?.message}
              {...register('password')}
            />
            <Alert tone="info">
              La personne reçoit un e-mail l'invitant à se connecter. Elle devra choisir son propre mot de passe dès la première connexion ; le mot de passe provisoire expire au bout de 7 jours.
            </Alert>
          </div>
        ) : null}
      </form>
    </Modal>
  )
}
