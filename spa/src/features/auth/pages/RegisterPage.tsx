import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { IdCard, Mail, MailCheck, Phone, UserPlus } from 'lucide-react'
import { useForm, useWatch } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { z } from 'zod'
import { Alert, Button, Input, PasswordInput } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { ChampsRattachement } from '@/features/admin/components/ChampsRattachement'
import { api } from '@/lib/api'
import { appliquerErreursChamps, messageErreur } from '../errors'
import { emailSchema, nouveauMotDePasseSchema } from '../schemas'

const requis = (message: string) => z.string().trim().min(1, message).max(100)

const schema = z
  .object({
    ine: z
      .string()
      .trim()
      .toUpperCase()
      .regex(/^[A-Z0-9]{6,30}$/, "L'INE ne contient que des lettres et des chiffres (6 à 30 caractères)."),
    email: emailSchema,
    prenom: requis('Saisissez votre prénom.'),
    nom: requis('Saisissez votre nom.'),
    telephone: z.string().trim().max(30),
    password: nouveauMotDePasseSchema,
    password_confirmation: z.string(),
    departement_id: z.string(),
    filiere_id: z.string(),
    classe_id: z.string(),
  })
  .refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], error: 'Les deux mots de passe ne correspondent pas.' })

type Valeurs = z.infer<typeof schema>

/** Inscription publique d'un étudiant (confirmation par e-mail, puis activation). */
export function RegisterPage() {
  const { t } = useTranslation('auth')
  const {
    register,
    handleSubmit,
    setError,
    getValues,
    setValue,
    control,
    formState: { errors },
  } = useForm<Valeurs>({
    resolver: zodResolver(schema),
    defaultValues: { ine: '', email: '', prenom: '', nom: '', telephone: '', password: '', password_confirmation: '', departement_id: '', filiere_id: '', classe_id: '' },
  })
  const [departementId, filiereId, classeId] = useWatch({ control, name: ['departement_id', 'filiere_id', 'classe_id'] })
  const inscription = useMutation({
    mutationFn: (v: Valeurs) =>
      api.post<{ message: string }>('/auth/register', {
        ...v,
        telephone: v.telephone || null,
        departement_id: v.departement_id || null,
        filiere_id: v.filiere_id || null,
        classe_id: v.classe_id || null,
      }),
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['ine', 'email', 'prenom', 'nom', 'telephone', 'password', 'password_confirmation', 'departement_id', 'filiere_id', 'classe_id'])
    },
  })

  if (inscription.isSuccess) {
    return (
      <AuthLayout title={t('inscription.succesTitre')} icon={<MailCheck aria-hidden className="size-5 text-forest" />}>
        <div className="flex flex-col gap-4">
          <Alert tone="success">{t('inscription.succes', { email: getValues('email') })}</Alert>
          <Link to="/connexion" className="text-center text-sm font-medium text-forest hover:underline">
            {t('oublie.retourConnexion')}
          </Link>
        </div>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout large title={t('inscription.titre')} subtitle={t('inscription.sousTitre')} icon={<UserPlus aria-hidden className="size-5 text-forest" />}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          inscription.mutate(v)
        })}
      >
        {inscription.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(inscription.error)}</Alert> : null}
        <Input
          placeholder="ex. N01234520231"
          id="ine"
          label={t('inscription.ine')}
          hint={t('inscription.ineAide')}
          icon={<IdCard aria-hidden className="size-4" />}
          error={errors.ine?.message}
          {...register('ine')}
        />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input placeholder="ex. Aminata" id="prenom" autoComplete="given-name" label={t('inscription.prenom')} error={errors.prenom?.message} {...register('prenom')} />
          <Input placeholder="ex. Sawadogo" id="nom" autoComplete="family-name" label={t('inscription.nom')} error={errors.nom?.message} {...register('nom')} />
        </div>
        <Input
          placeholder="prenom.nom@exemple.bf"
          id="email"
          type="email"
          autoComplete="email"
          label={t('connexion.email')}
          icon={<Mail aria-hidden className="size-4" />}
          error={errors.email?.message}
          {...register('email')}
        />
        <Input
          placeholder="ex. +226 70 12 34 56"
          id="telephone"
          type="tel"
          autoComplete="tel"
          label={t('inscription.telephone')}
          icon={<Phone aria-hidden className="size-4" />}
          error={errors.telephone?.message}
          {...register('telephone')}
        />
        <fieldset className="flex flex-col gap-3 rounded-[10px] border border-border p-3">
          <legend className="px-1 text-sm font-medium text-fg">{t('inscription.rattachement')}</legend>
          <p className="text-xs text-fg-muted">{t('inscription.rattachementAide')}</p>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <ChampsRattachement
              prefixe="inscription-"
              valeur={{ departement_id: departementId, filiere_id: filiereId, classe_id: classeId }}
              erreurs={{ departement_id: errors.departement_id?.message, filiere_id: errors.filiere_id?.message, classe_id: errors.classe_id?.message }}
              onChange={(r) => {
                setValue('departement_id', r.departement_id)
                setValue('filiere_id', r.filiere_id)
                setValue('classe_id', r.classe_id)
              }}
            />
          </div>
        </fieldset>
        <PasswordInput
          placeholder="12 caractères minimum"
          id="password"
          autoComplete="new-password"
          label={t('connexion.motDePasse')}
          hint={t('champs.regles')}
          error={errors.password?.message}
          {...register('password')}
        />
        <PasswordInput
          placeholder="Saisissez à nouveau le mot de passe"
          id="password_confirmation"
          autoComplete="new-password"
          label={t('champs.confirmation')}
          error={errors.password_confirmation?.message}
          {...register('password_confirmation')}
        />
        <Button type="submit" size="lg" loading={inscription.isPending} icon={<UserPlus aria-hidden className="size-4" />}>
          {t('inscription.action')}
        </Button>
        <Link to="/connexion" className="text-center text-sm font-medium text-fg-muted hover:text-fg">
          {t('inscription.dejaCompte')}
        </Link>
      </form>
    </AuthLayout>
  )
}
