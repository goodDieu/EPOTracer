import { zodResolver } from '@hookform/resolvers/zod'
import { ShieldCheck } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { Alert, Button, PasswordInput, useToast } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { appliquerErreursChamps, messageErreur } from '../errors'
import { useChangePassword } from '../hooks'
import { changeSchema, type ChangeValues } from '../schemas'

/** Changement de mot de passe imposé (premier accès ou mot de passe expiré). */
export function ChangePasswordPage() {
  const { t } = useTranslation('auth')
  const navigate = useNavigate()
  const toast = useToast()
  const changement = useChangePassword()

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<ChangeValues>({
    resolver: zodResolver(changeSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })

  const soumettre = handleSubmit((v) => {
    changement.mutate(v, {
      onSuccess: () => {
        toast.show(t('changer.succes'), 'success')
        void navigate('/', { replace: true })
      },
      onError: (e) => {
        appliquerErreursChamps(e, setError, ['current_password', 'password', 'password_confirmation'])
      },
    })
  })

  const erreurGenerale = changement.isError && !errors.current_password && !errors.password && !errors.password_confirmation

  return (
    <AuthLayout title={t('changer.titre')} subtitle={t('changer.sousTitre')} icon={<ShieldCheck aria-hidden className="size-5 text-forest" />}>
      <form noValidate onSubmit={soumettre} className="flex flex-col gap-4">
        {erreurGenerale ? <Alert tone="danger">{messageErreur(changement.error)}</Alert> : null}
        <PasswordInput
          placeholder="Votre mot de passe actuel"
          id="current_password"
          autoComplete="current-password"
          label={t('changer.actuel')}
          error={errors.current_password?.message}
          {...register('current_password')}
        />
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
        <Button type="submit" size="lg" loading={changement.isPending} icon={<ShieldCheck aria-hidden className="size-4" />}>
          {t('changer.action')}
        </Button>
      </form>
    </AuthLayout>
  )
}
