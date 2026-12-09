import { useState } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { Briefcase, GraduationCap, LogIn, Mail, MailCheck } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { Alert, Button, Input, PasswordInput, useToast } from '@/components/ui'
import { AuthLayout } from '@/components/layout/AuthLayout'
import { ApiError } from '@/lib/api'
import { authApi } from '../api'
import { appliquerErreursChamps, messageErreur } from '../errors'
import { useLogin } from '../hooks'
import { loginSchema, type LoginValues } from '../schemas'

const TONS_INFORMATIFS = new Set(['COMPTE_EN_ATTENTE_ACTIVATION', 'COMPTE_NON_CONFIRME'])

export function LoginPage() {
  const { t } = useTranslation('auth')
  const navigate = useNavigate()
  const location = useLocation()
  const toast = useToast()
  const login = useLogin()
  const [renvoiEnCours, setRenvoiEnCours] = useState(false)

  const {
    register,
    handleSubmit,
    getValues,
    setError,
    formState: { errors },
  } = useForm<LoginValues>({ resolver: zodResolver(loginSchema), defaultValues: { email: '', password: '' } })

  const destination = (location.state as { depuis?: string } | null)?.depuis ?? '/'
  const erreur = login.error
  const code = erreur instanceof ApiError ? erreur.code : undefined

  const soumettre = handleSubmit((valeurs) => {
    login.mutate(valeurs, {
      onSuccess: () => {
        void navigate(destination, { replace: true })
      },
      onError: (e) => {
        appliquerErreursChamps(e, setError, ['email', 'password'])
      },
    })
  })

  const renvoyerConfirmation = async () => {
    setRenvoiEnCours(true)
    try {
      const { message } = await authApi.resendVerification(getValues('email'))
      toast.show(message, 'success')
    } catch (e) {
      toast.show(messageErreur(e), 'error')
    } finally {
      setRenvoiEnCours(false)
    }
  }

  return (
    <AuthLayout title={t('connexion.titre')} subtitle={t('connexion.sousTitre')}>
      <form onSubmit={soumettre} noValidate className="flex flex-col gap-4">
        {erreur && !(erreur instanceof ApiError && erreur.status === 422 && erreur.code === 'VALIDATION') ? (
          <Alert tone={code && TONS_INFORMATIFS.has(code) ? 'warning' : 'danger'}>
            <p>{messageErreur(erreur)}</p>
            {code === 'COMPTE_NON_CONFIRME' ? (
              <Button variant="secondary" size="sm" className="mt-2" icon={<MailCheck aria-hidden className="size-4" />} loading={renvoiEnCours} onClick={renvoyerConfirmation}>
                {t('renvoyerConfirmation')}
              </Button>
            ) : null}
          </Alert>
        ) : null}

        <Input
          id="email"
          type="email"
          autoComplete="username"
          label={t('connexion.email')}
          placeholder={t('connexion.emailPlaceholder')}
          icon={<Mail aria-hidden className="size-4" />}
          error={errors.email?.message}
          {...register('email')}
        />

        <PasswordInput id="password" autoComplete="current-password" label={t('connexion.motDePasse')} error={errors.password?.message} {...register('password')} />

        <div className="flex justify-end">
          <Link to="/mot-de-passe-oublie" className="text-sm font-medium text-primary-700 hover:underline dark:text-primary-200">
            {t('connexion.oublie')}
          </Link>
        </div>

        <Button type="submit" size="lg" loading={login.isPending} icon={<LogIn aria-hidden className="size-4" />}>
          {t('connexion.action')}
        </Button>
      </form>
      <div className="mt-6 flex flex-col items-center gap-2 border-t border-border pt-5 text-sm">
        <p className="text-fg-muted">{t('connexion.pasDeCompte')}</p>
        <div className="flex flex-wrap justify-center gap-2">
          <Link to="/inscription" className="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 font-medium text-fg hover:bg-surface-muted">
            <GraduationCap aria-hidden className="size-4 text-primary-600" />
            {t('connexion.inscriptionEtudiant')}
          </Link>
          <Link to="/inscription-entreprise" className="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 font-medium text-fg hover:bg-surface-muted">
            <Briefcase aria-hidden className="size-4 text-primary-600" />
            {t('connexion.inscriptionEntreprise')}
          </Link>
        </div>
      </div>
    </AuthLayout>
  )
}
