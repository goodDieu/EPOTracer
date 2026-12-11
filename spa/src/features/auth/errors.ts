import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import i18n from '@/app/i18n'
import { ApiError } from '@/lib/api'
import authFr from './locales/fr.json'

type CodeConnu = keyof (typeof authFr)['erreurs']

function estCodeConnu(code: string | undefined): code is CodeConnu {
  return code !== undefined && Object.hasOwn(authFr.erreurs, code)
}

/** Message lisible pour une erreur d'API (code connu traduit, sinon message serveur). */
export function messageErreur(erreur: unknown): string {
  if (erreur instanceof ApiError) {
    if (estCodeConnu(erreur.code)) return i18n.t(`erreurs.${erreur.code}`, { ns: 'auth' })
    return erreur.message
  }
  return i18n.t('erreurInattendue')
}

/** Reporte les erreurs de validation 422 de l'API sur les champs du formulaire. */
export function appliquerErreursChamps<T extends FieldValues>(erreur: unknown, setError: UseFormSetError<T>, champs: readonly Path<T>[]): boolean {
  if (!(erreur instanceof ApiError) || erreur.status !== 422) return false
  let applique = false
  for (const champ of champs) {
    const message = erreur.errors[champ]?.[0]
    if (message) {
      setError(champ, { type: 'server', message })
      applique = true
    }
  }
  return applique
}

/** Erreurs de validation 422 de l'API pour des champs non gérés par react-hook-form. */
export function champsErreurs<K extends string>(erreur: unknown, champs: readonly K[]): Partial<Record<K, string>> {
  if (!(erreur instanceof ApiError) || erreur.status !== 422) return {}
  const resultat: Partial<Record<K, string>> = {}
  for (const champ of champs) {
    const message = erreur.errors[champ]?.[0]
    if (message) resultat[champ] = message
  }
  return resultat
}
