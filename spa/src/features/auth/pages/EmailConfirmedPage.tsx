import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { CircleCheckBig, Hourglass, LinkIcon, LogIn, Mail, Send } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { Alert, Button, Input } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { authApi } from '../api'
import { messageErreur } from '../errors'
import { forgotSchema, type ForgotValues } from '../schemas'

/** Page d'arrivée du lien de confirmation d'adresse e-mail. */
export function EmailConfirmedPage() {
  const { t } = useTranslation('auth')
  const [params] = useSearchParams()
  const etat = params.get('etat')

  const renvoi = useMutation({ mutationFn: (v: ForgotValues) => authApi.resendVerification(v.email) })
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ForgotValues>({ resolver: zodResolver(forgotSchema), defaultValues: { email: '' } })

  const lienConnexion = (
    <Link to="/connexion" className="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-forest px-5 text-base font-bold text-on-primary hover:bg-forest-deep">
      <LogIn aria-hidden className="size-4" />
      {t('emailConfirme.allerConnexion')}
    </Link>
  )

  if (etat === 'actif') {
    return (
      <AuthLayout title={t('emailConfirme.titreActif')} icon={<CircleCheckBig aria-hidden className="size-5 text-success" />}>
        <div className="flex flex-col gap-4">
          <Alert tone="success">{t('emailConfirme.texteActif')}</Alert>
          {lienConnexion}
        </div>
      </AuthLayout>
    )
  }

  if (etat === 'attente') {
    return (
      <AuthLayout title={t('emailConfirme.titreAttente')} icon={<Hourglass aria-hidden className="size-5 text-warning" />}>
        <div className="flex flex-col gap-4">
          <Alert tone="info">{t('emailConfirme.texteAttente')}</Alert>
          {lienConnexion}
        </div>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout title={t('emailConfirme.titreInvalide')} subtitle={t('emailConfirme.texteInvalide')} icon={<LinkIcon aria-hidden className="size-5 text-danger" />}>
      {renvoi.isSuccess ? (
        <Alert tone="success">{t('emailConfirme.renvoye')}</Alert>
      ) : (
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={handleSubmit((v) => {
            renvoi.mutate(v)
          })}
        >
          {renvoi.isError ? <Alert tone="danger">{messageErreur(renvoi.error)}</Alert> : null}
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
          <Button type="submit" size="lg" loading={renvoi.isPending} icon={<Send aria-hidden className="size-4" />}>
            {t('emailConfirme.renvoyer')}
          </Button>
          <Link to="/connexion" className="text-center text-sm font-medium text-fg-muted hover:text-fg">
            {t('oublie.retourConnexion')}
          </Link>
        </form>
      )}
    </AuthLayout>
  )
}
