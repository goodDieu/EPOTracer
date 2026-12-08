import { z } from 'zod'
import i18n from '@/app/i18n'
import type authFr from './locales/fr.json'

type CleValidation = keyof (typeof authFr)['validation']

const t = (cle: `validation.${CleValidation}`) => i18n.t(cle, { ns: 'auth' })

export const emailSchema = z
  .string()
  .trim()
  .min(1, { error: () => t('validation.emailRequis') })
  .pipe(z.email({ error: () => t('validation.emailInvalide') }))

/** Même politique que l'API : 12 caractères, lettres, chiffres, symboles. */
export const nouveauMotDePasseSchema = z
  .string()
  .min(12, { error: () => t('validation.longueur') })
  .regex(/\p{L}/u, { error: () => t('validation.lettres') })
  .regex(/\p{N}/u, { error: () => t('validation.chiffres') })
  .regex(/[^\p{L}\p{N}\s]/u, { error: () => t('validation.symboles') })

export const loginSchema = z.object({
  email: emailSchema,
  password: z.string().min(1, { error: () => t('validation.motDePasseRequis') }),
})

export const forgotSchema = z.object({ email: emailSchema })

const confirmation = (d: { password: string; password_confirmation: string }) => d.password === d.password_confirmation

export const resetSchema = z
  .object({ password: nouveauMotDePasseSchema, password_confirmation: z.string() })
  .refine(confirmation, { path: ['password_confirmation'], error: () => t('validation.confirmation') })

export const changeSchema = z
  .object({
    current_password: z.string().min(1, { error: () => t('validation.motDePasseRequis') }),
    password: nouveauMotDePasseSchema,
    password_confirmation: z.string(),
  })
  .refine(confirmation, { path: ['password_confirmation'], error: () => t('validation.confirmation') })
  .refine((d) => d.password !== d.current_password, { path: ['password'], error: () => t('validation.different') })

export type LoginValues = z.infer<typeof loginSchema>
export type ForgotValues = z.infer<typeof forgotSchema>
export type ResetValues = z.infer<typeof resetSchema>
export type ChangeValues = z.infer<typeof changeSchema>
