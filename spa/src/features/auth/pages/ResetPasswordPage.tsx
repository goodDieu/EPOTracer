import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { KeyRound, Save } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Alert, Button, PasswordInput, useToast } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { authApi } from '../api'
import { appliquerErreursChamps, messageErreur } from '../errors'
import { resetSchema, type ResetValues } from '../schemas'

export function ResetPasswordPage() {
  const { t } = useTranslation('auth')
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const toast = useToast()
  const token = params.get('token') ?? ''
  const email = params.get('email') ?? ''

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<ResetValues>({ resolver: zodResolver(resetSchema), defaultValues: { password: '', password_confirmation: '' } })

  const reinitialisation = useMutation({
    mutationFn: (v: ResetValues) => authApi.resetPassword({ ...v, token, email }),
    onSuccess: () => {
      toast.show(t('reinitialiser.succes'), 'success')
      void navigate('/connexion', { replace: true })
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['password', 'password_confirmation'])
    },
  })

  return (
    <AuthLayout title={t('reinitialiser.titre')} subtitle={t('reinitialiser.sousTitre')} icon={<KeyRound aria-hidden className="size-5 text-forest" />}>
      {!token || !email ? (
        <div className="flex flex-col gap-4">
          <Alert tone="warning">{t('reinitialiser.lienIncomplet')}</Alert>
          <Link to="/mot-de-passe-oublie" className="text-sm font-medium text-forest hover:underline">
            {t('oublie.titre')}
          </Link>
        </div>
      ) : (
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={handleSubmit((v) => {
            reinitialisation.mutate(v)
          })}
        >
          {reinitialisation.isError && !errors.password ? <Alert tone="danger">{messageErreur(reinitialisation.error)}</Alert> : null}
          <PasswordInput
            placeholder="12 caractères minimum"
            id="password"
            autoComplete="new-password"
            label={t('champs.nouveau')}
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
          <Button type="submit" size="lg" loading={reinitialisation.isPending} icon={<Save aria-hidden className="size-4" />}>
            {t('reinitialiser.action')}
          </Button>
        </form>
      )}
    </AuthLayout>
  )
}
