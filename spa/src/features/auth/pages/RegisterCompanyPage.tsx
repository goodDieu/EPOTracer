import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Briefcase, Building2, Globe, Mail, MailCheck, Send } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { z } from 'zod'
import { Alert, Button, Input, PasswordInput, Select } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { api } from '@/lib/api'
import type { Option } from '@/lib/types'
import { appliquerErreursChamps, messageErreur } from '../errors'
import { emailSchema, nouveauMotDePasseSchema } from '../schemas'

const schema = z
  .object({
    prenom: z.string().trim().min(1, 'Saisissez votre prénom.').max(100),
    nom: z.string().trim().min(1, 'Saisissez votre nom.').max(100),
    email: emailSchema,
    poste: z.string().trim().max(100),
    raison_sociale: z.string().trim().min(1, 'Saisissez la raison sociale.').max(200),
    secteur_activite: z.string().trim().max(100),
    ville: z.string().trim().max(100),
    site_web: z.union([z.literal(''), z.url({ protocol: /^https?$/, error: 'Saisissez une adresse commençant par http:// ou https://.' })]),
    departement_id: z.string().min(1, 'Choisissez le département concerné.'),
    password: nouveauMotDePasseSchema,
    password_confirmation: z.string(),
  })
  .refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], error: 'Les deux mots de passe ne correspondent pas.' })

type Valeurs = z.infer<typeof schema>
const CHAMPS = ['prenom', 'nom', 'email', 'poste', 'raison_sociale', 'secteur_activite', 'ville', 'site_web', 'departement_id', 'password', 'password_confirmation'] as const

/** Demande de compte partenaire par une entreprise. */
export function RegisterCompanyPage() {
  const { t } = useTranslation('auth')
  const departements = useQuery({
    queryKey: ['references', 'departements', 'public'],
    queryFn: async () => (await api.get<{ data: Option[] }>('/references/departements')).data,
  })
  const {
    register,
    handleSubmit,
    setError,
    getValues,
    formState: { errors },
  } = useForm<Valeurs>({
    resolver: zodResolver(schema),
    defaultValues: Object.fromEntries(CHAMPS.map((c) => [c, ''])) as Valeurs,
  })
  const demande = useMutation({
    mutationFn: (v: Valeurs) => api.post<{ message: string }>('/auth/register-company', Object.fromEntries(Object.entries(v).map(([k, x]) => [k, x === '' ? null : x]))),
    onError: (e) => {
      appliquerErreursChamps(e, setError, [...CHAMPS])
    },
  })

  if (demande.isSuccess) {
    return (
      <AuthLayout title={t('entreprise.succesTitre')} icon={<MailCheck aria-hidden className="size-5 text-forest" />}>
        <div className="flex flex-col gap-4">
          <Alert tone="success">{t('entreprise.succes', { email: getValues('email') })}</Alert>
          <Link to="/connexion" className="text-center text-sm font-medium text-forest hover:underline">
            {t('oublie.retourConnexion')}
          </Link>
        </div>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout large title={t('entreprise.titre')} subtitle={t('entreprise.sousTitre')} icon={<Briefcase aria-hidden className="size-5 text-forest" />}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          demande.mutate(v)
        })}
      >
        {demande.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(demande.error)}</Alert> : null}
        <fieldset className="flex flex-col gap-4">
          <legend className="mb-1 text-sm font-semibold text-fg">{t('entreprise.sectionEntreprise')}</legend>
          <Input
            placeholder="ex. Faso Tech SARL"
            id="raison_sociale"
            label={t('entreprise.raisonSociale')}
            icon={<Building2 aria-hidden className="size-4" />}
            error={errors.raison_sociale?.message}
            {...register('raison_sociale')}
          />
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input placeholder="ex. Services numériques" id="secteur_activite" label={t('entreprise.secteur')} error={errors.secteur_activite?.message} {...register('secteur_activite')} />
            <Input placeholder="ex. Ouagadougou" id="ville" label={t('entreprise.ville')} error={errors.ville?.message} {...register('ville')} />
          </div>
          <Input
            id="site_web"
            type="url"
            label={t('entreprise.siteWeb')}
            placeholder="https://"
            icon={<Globe aria-hidden className="size-4" />}
            error={errors.site_web?.message}
            {...register('site_web')}
          />
          <Select
            id="departement_id"
            label={t('entreprise.departement')}
            placeholder="Choisir un département"
            options={(departements.data ?? []).map((d) => ({ value: d.id, label: d.libelle }))}
            error={errors.departement_id?.message}
            {...register('departement_id')}
          />
        </fieldset>
        <fieldset className="flex flex-col gap-4">
          <legend className="mb-1 text-sm font-semibold text-fg">{t('entreprise.sectionVous')}</legend>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input placeholder="ex. Aminata" id="prenom" autoComplete="given-name" label={t('inscription.prenom')} error={errors.prenom?.message} {...register('prenom')} />
            <Input placeholder="ex. Sawadogo" id="nom" autoComplete="family-name" label={t('inscription.nom')} error={errors.nom?.message} {...register('nom')} />
          </div>
          <Input placeholder="ex. Directeur technique" id="poste" label={t('entreprise.poste')} error={errors.poste?.message} {...register('poste')} />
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
        </fieldset>
        <Button type="submit" size="lg" loading={demande.isPending} icon={<Send aria-hidden className="size-4" />}>
          {t('entreprise.action')}
        </Button>
        <Link to="/connexion" className="text-center text-sm font-medium text-fg-muted hover:text-fg">
          {t('inscription.dejaCompte')}
        </Link>
      </form>
    </AuthLayout>
  )
}
