import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { GraduationCap, KeyRound, Save, ShieldCheck, UserRound } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { Alert, Badge, Button, Card, CardBody, CardHeader, Input, PageHeader, PasswordInput, useToast } from '@/components/ui'
import { ChampsRattachement, type Rattachement } from '@/features/admin/components/ChampsRattachement'
import { appliquerErreursChamps, champsErreurs, messageErreur } from '@/features/auth/errors'
import { ME_KEY, useChangePassword, useUtilisateur } from '@/features/auth/hooks'
import { compteApi } from '@/features/compte/api'
import { changeSchema, nouveauMotDePasseSchema, type ChangeValues } from '@/features/auth/schemas'
import { api } from '@/lib/api'
import { formatDateHeure } from '@/lib/format'

const defautSchema = z
  .object({ current_password: z.string().min(1, 'Saisissez votre mot de passe actuel.'), password: nouveauMotDePasseSchema, password_confirmation: z.string() })
  .refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], error: 'Les deux mots de passe ne correspondent pas.' })
type DefautValeurs = z.infer<typeof defautSchema>

/** Profil : identité modifiable (nom, prénom, téléphone) et, pour l'admin, mot de passe par défaut. */
export function ProfilPage() {
  const utilisateur = useUtilisateur()

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <PageHeader eyebrow="Compte" title="Mon profil" icon={<UserRound aria-hidden className="size-5" />} />
      <Card>
        <CardBody className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <p className="text-lg font-semibold text-fg">{utilisateur.nom_complet}</p>
            <p className="text-sm text-fg-muted">{utilisateur.email}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Badge tone="primary">{utilisateur.type_profil.libelle}</Badge>
            {utilisateur.chef_departement ? <Badge tone="info">Chef du département {utilisateur.chef_departement.departement}</Badge> : null}
          </div>
        </CardBody>
      </Card>
      {utilisateur.rattachement ? <RattachementCard /> : null}
      <IdentiteForm />
      {utilisateur.type_profil.code === 'ADMINISTRATEUR' ? <MotDePasseParDefaut /> : null}
    </div>
  )
}

export function ChangerMotDePasse() {
  const toast = useToast()
  const changement = useChangePassword()
  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<ChangeValues>({
    resolver: zodResolver(changeSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })

  return (
    <Card>
      <CardHeader title="Changer mon mot de passe" icon={<ShieldCheck aria-hidden className="size-4 text-forest" />} />
      <CardBody>
        <form
          noValidate
          className="grid grid-cols-1 gap-4 sm:grid-cols-3"
          onSubmit={handleSubmit((v) => {
            changement.mutate(v, {
              onSuccess: () => {
                toast.show('Votre mot de passe a été modifié.', 'success')
                reset()
              },
              onError: (e) => {
                appliquerErreursChamps(e, setError, ['current_password', 'password', 'password_confirmation'])
              },
            })
          })}
        >
          <PasswordInput
            placeholder="Votre mot de passe actuel"
            id="profil-actuel"
            autoComplete="current-password"
            label="Mot de passe actuel"
            error={errors.current_password?.message}
            {...register('current_password')}
          />
          <PasswordInput placeholder="12 caractères minimum" id="profil-nouveau" autoComplete="new-password" label="Nouveau mot de passe" error={errors.password?.message} {...register('password')} />
          <PasswordInput
            placeholder="Saisissez à nouveau le mot de passe"
            id="profil-confirmation"
            autoComplete="new-password"
            label="Confirmation"
            error={errors.password_confirmation?.message}
            {...register('password_confirmation')}
          />
          <p className="text-xs text-fg-muted sm:col-span-2">12 caractères minimum, avec des lettres, des chiffres et des symboles.</p>
          <div className="flex justify-end">
            <Button type="submit" loading={changement.isPending} icon={<ShieldCheck aria-hidden className="size-4" />}>
              Changer
            </Button>
          </div>
        </form>
      </CardBody>
    </Card>
  )
}

function MotDePasseParDefaut() {
  const toast = useToast()
  const client = useQueryClient()
  const etat = useQuery({
    queryKey: ['me', 'mot-de-passe-par-defaut'],
    queryFn: async () => (await api.get<{ data: { defini: boolean; defini_le: string | null } }>('/me/mot-de-passe-par-defaut')).data,
  })
  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<DefautValeurs>({
    resolver: zodResolver(defautSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })
  const enregistrement = useMutation({
    mutationFn: (v: DefautValeurs) => api.put<{ message: string }>('/me/mot-de-passe-par-defaut', v),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      reset()
      void client.invalidateQueries({ queryKey: ['me', 'mot-de-passe-par-defaut'] })
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['current_password', 'password', 'password_confirmation'])
    },
  })

  return (
    <Card>
      <CardHeader title="Mot de passe par défaut des nouveaux comptes" icon={<KeyRound aria-hidden className="size-4 text-forest" />} />
      <CardBody className="flex flex-col gap-4">
        <p className="text-sm text-fg-muted">
          Ce mot de passe provisoire est attribué aux comptes que vous créez : vous n'avez plus à en saisir un à chaque fois. Communiquez-le de vive voix ou par un autre canal ; il n'apparaît jamais
          dans les e-mails. Chaque personne le remplace dès sa première connexion.
        </p>
        {etat.data?.defini ? (
          <Alert tone="success">Défini le {formatDateHeure(etat.data.defini_le)}. Pour des raisons de sécurité, il ne peut pas être affiché ; vous pouvez le remplacer.</Alert>
        ) : (
          <Alert tone="warning">Aucun mot de passe par défaut : vous devrez saisir un mot de passe provisoire à chaque création de compte.</Alert>
        )}
        {enregistrement.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
        <form
          noValidate
          className="grid grid-cols-1 gap-4 sm:grid-cols-3"
          onSubmit={handleSubmit((v) => {
            enregistrement.mutate(v)
          })}
        >
          <PasswordInput
            placeholder="Votre mot de passe actuel"
            id="defaut-actuel"
            autoComplete="current-password"
            label="Votre mot de passe actuel"
            error={errors.current_password?.message}
            {...register('current_password')}
          />
          <PasswordInput
            placeholder="12 caractères minimum"
            id="defaut-nouveau"
            autoComplete="new-password"
            label="Mot de passe par défaut"
            error={errors.password?.message}
            {...register('password')}
          />
          <PasswordInput
            placeholder="Saisissez à nouveau le mot de passe"
            id="defaut-confirmation"
            autoComplete="new-password"
            label="Confirmation"
            error={errors.password_confirmation?.message}
            {...register('password_confirmation')}
          />
          <div className="flex justify-end sm:col-span-3">
            <Button type="submit" loading={enregistrement.isPending} icon={<KeyRound aria-hidden className="size-4" />}>
              {etat.data?.defini ? 'Remplacer' : 'Définir'}
            </Button>
          </div>
        </form>
      </CardBody>
    </Card>
  )
}

const identiteSchema = z.object({
  prenom: z.string().trim().min(1, 'Saisissez votre prénom.').max(100),
  nom: z.string().trim().min(1, 'Saisissez votre nom.').max(100),
  telephone: z
    .string()
    .trim()
    .max(30)
    .regex(/^$|^[+0-9 ().-]{6,30}$/, 'Numéro invalide (chiffres, espaces et « + »).'),
})
type IdentiteValeurs = z.infer<typeof identiteSchema>

function IdentiteForm() {
  const utilisateur = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isDirty },
  } = useForm<IdentiteValeurs>({
    resolver: zodResolver(identiteSchema),
    defaultValues: { prenom: utilisateur.prenom, nom: utilisateur.nom, telephone: utilisateur.telephone ?? '' },
  })
  const enregistrement = useMutation({
    mutationFn: (v: IdentiteValeurs) => compteApi.modifierProfil({ ...v, telephone: v.telephone || null }),
    onSuccess: (r) => {
      toast.show('Profil mis à jour.', 'success')
      client.setQueryData(ME_KEY, r.data)
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['prenom', 'nom', 'telephone'])
    },
  })
  return (
    <Card>
      <CardHeader title="Mes informations" description="L'adresse électronique est gérée par l'administration." icon={<UserRound aria-hidden className="size-4 text-forest" />} />
      <CardBody>
        <form
          noValidate
          className="grid grid-cols-1 gap-4 sm:grid-cols-2"
          onSubmit={handleSubmit((v) => {
            enregistrement.mutate(v)
          })}
        >
          {enregistrement.isError && !Object.keys(errors).length ? (
            <div className="sm:col-span-2">
              <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert>
            </div>
          ) : null}
          <Input id="profil-prenom" label="Prénom" placeholder="ex. Aminata" autoComplete="given-name" error={errors.prenom?.message} {...register('prenom')} />
          <Input id="profil-nom" label="Nom" placeholder="ex. Sawadogo" autoComplete="family-name" error={errors.nom?.message} {...register('nom')} />
          <Input id="profil-telephone" type="tel" label="Téléphone" placeholder="ex. +226 70 12 34 56" autoComplete="tel" error={errors.telephone?.message} {...register('telephone')} />
          <div className="flex items-end justify-end sm:col-span-2">
            <Button type="submit" disabled={!isDirty} loading={enregistrement.isPending}>
              Enregistrer
            </Button>
          </div>
        </form>
      </CardBody>
    </Card>
  )
}

/**
 * Étudiant : rattachement Département → Filière → Classe. Tant que la classe n'est pas fixée, l'étudiant le complète
 * lui-même (étape par étape) ; ensuite seule l'administration peut le changer.
 */
function RattachementCard() {
  const utilisateur = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const actuel = utilisateur.rattachement
  const [valeur, setValeur] = useState<Rattachement>({
    departement_id: actuel?.departement?.id ?? '',
    filiere_id: actuel?.filiere?.id ?? '',
    classe_id: actuel?.classe?.id ?? '',
  })
  const enregistrement = useMutation({
    mutationFn: (v: Rattachement) => compteApi.modifierProfil({ departement_id: v.departement_id || null, filiere_id: v.filiere_id || null, classe_id: v.classe_id || null }),
    onSuccess: (r) => {
      toast.show(r.data.rattachement?.complet ? 'Rattachement enregistré : vous pouvez créer ou rejoindre une équipe.' : 'Rattachement enregistré. Complétez-le jusqu’à la classe.', 'success')
      client.setQueryData(ME_KEY, r.data)
      void client.invalidateQueries({ queryKey: ['equipes'] })
    },
  })
  if (!actuel) return null
  const erreurs = champsErreurs(enregistrement.error, ['departement_id', 'filiere_id', 'classe_id'])

  return (
    <Card>
      <CardHeader
        title="Mon rattachement"
        description={actuel.complet ? 'Fixé : pour le changer, adressez-vous à la scolarité.' : 'Département, filière puis classe. Votre classe est nécessaire pour créer ou rejoindre une équipe.'}
        icon={<GraduationCap aria-hidden className="size-4 text-forest" />}
      />
      <CardBody>
        {actuel.complet ? (
          <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
            {(
              [
                ['Département', actuel.departement?.nom],
                ['Filière', actuel.filiere?.nom],
                ['Classe', actuel.classe?.nom],
              ] as const
            ).map(([terme, definition]) => (
              <div key={terme}>
                <dt className="text-fg-muted">{terme}</dt>
                <dd className="font-medium text-fg">{definition}</dd>
              </div>
            ))}
          </dl>
        ) : (
          <form
            noValidate
            className="grid grid-cols-1 gap-4 sm:grid-cols-3"
            onSubmit={(e) => {
              e.preventDefault()
              enregistrement.mutate(valeur)
            }}
          >
            <div className="sm:col-span-3">
              <Alert tone="warning">Votre rattachement est incomplet : choisissez votre département, votre filière puis votre classe.</Alert>
            </div>
            {enregistrement.isError && Object.keys(erreurs).length === 0 ? (
              <div className="sm:col-span-3">
                <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert>
              </div>
            ) : null}
            <ChampsRattachement prefixe="profil-" facultatif={false} valeur={valeur} onChange={setValeur} erreurs={erreurs} />
            <div className="flex justify-end sm:col-span-3">
              <Button type="submit" loading={enregistrement.isPending} disabled={!valeur.departement_id} icon={<Save aria-hidden className="size-4" />}>
                Enregistrer mon rattachement
              </Button>
            </div>
          </form>
        )}
      </CardBody>
    </Card>
  )
}
