import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { ArrowLeft, KeyRound, Mail, Send } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Alert, Button, Input } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { authApi } from '../api'
import { messageErreur } from '../errors'
import { forgotSchema, type ForgotValues } from '../schemas'

export function ForgotPasswordPage() {
  const { t } = useTranslation('auth')
  const demande = useMutation({ mutationFn: (v: ForgotValues) => authApi.forgotPassword(v.email) })
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ForgotValues>({ resolver: zodResolver(forgotSchema), defaultValues: { email: '' } })

  return (
    <AuthLayout title={t('oublie.titre')} subtitle={t('oublie.sousTitre')} icon={<KeyRound aria-hidden className="size-5 text-forest" />}>
      {demande.isSuccess ? (
        <div className="flex flex-col gap-4">
          <Alert tone="success">{t('oublie.envoye')}</Alert>
          <Link to="/connexion" className="inline-flex items-center gap-1.5 text-sm font-medium text-forest hover:underline">
            <ArrowLeft aria-hidden className="size-4" />
            {t('oublie.retourConnexion')}
          </Link>
        </div>
      ) : (
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={handleSubmit((v) => {
            demande.mutate(v)
          })}
        >
          {demande.isError ? <Alert tone="danger">{messageErreur(demande.error)}</Alert> : null}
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
          <Button type="submit" size="lg" loading={demande.isPending} icon={<Send aria-hidden className="size-4" />}>
            {t('oublie.action')}
          </Button>
          <Link to="/connexion" className="inline-flex items-center justify-center gap-1.5 text-sm font-medium text-fg-muted hover:text-fg">
            <ArrowLeft aria-hidden className="size-4" />
            {t('oublie.retourConnexion')}
          </Link>
        </form>
      )}
    </AuthLayout>
  )
}
