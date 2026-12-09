/**
 * Client HTTP de l'API EPOTracer.
 * Authentification Sanctum par cookie de session (même origine via le proxy Vite) :
 * - envoie toujours les cookies (credentials: 'include') ;
 * - récupère le cookie CSRF avant la première requête mutative ;
 * - en cas de 419 (jeton CSRF expiré), renouvelle le cookie et rejoue une seule fois ;
 * - en cas de 401, prévient l'application (session perdue).
 */

export const API_BASE = '/api/v1'

/** Marqueur posé quand une session ouverte expire (affichage de la page « Session expirée »). */
export const SESSION_EXPIREE = 'epotracer.session-expiree'

export interface ApiErrorBody {
  message?: string
  code?: string
  errors?: Record<string, string[]>
  [cle: string]: unknown
}

export class ApiError extends Error {
  readonly status: number
  readonly code: string | undefined
  readonly errors: Record<string, string[]>
  readonly body: ApiErrorBody

  constructor(status: number, body: ApiErrorBody) {
    super(body.message ?? 'Une erreur inattendue est survenue.')
    this.name = 'ApiError'
    this.status = status
    this.code = body.code
    this.errors = body.errors ?? {}
    this.body = body
  }
}

type Methode = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'

let surNonAuthentifie: (() => void) | null = null

/** Enregistre la réaction de l'application à une session perdue (401). */
export function onUnauthenticated(callback: (() => void) | null): void {
  surNonAuthentifie = callback
}

function lireCookie(nom: string): string | null {
  const ligne = document.cookie.split('; ').find((c) => c.startsWith(`${nom}=`))
  return ligne ? decodeURIComponent(ligne.slice(nom.length + 1)) : null
}

export async function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && lireCookie('XSRF-TOKEN')) return
  await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: { Accept: 'application/json' } })
}

async function lireCorps(reponse: Response): Promise<unknown> {
  if (reponse.status === 204) return null
  const texte = await reponse.text()
  if (!texte) return null
  try {
    return JSON.parse(texte) as unknown
  } catch {
    return { message: texte }
  }
}

function entetes(json: boolean): Record<string, string> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  const xsrf = lireCookie('XSRF-TOKEN')
  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf
  if (json) headers['Content-Type'] = 'application/json'
  return headers
}

export async function apiRequest<T>(methode: Methode, chemin: string, corps?: unknown, dejaRejouee = false): Promise<T> {
  if (methode !== 'GET') await ensureCsrfCookie()

  const formulaire = corps instanceof FormData
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    method: methode,
    credentials: 'include',
    headers: entetes(corps !== undefined && !formulaire),
    body: corps === undefined ? undefined : formulaire ? corps : JSON.stringify(corps),
  })

  if (reponse.status === 419 && !dejaRejouee) {
    await ensureCsrfCookie(true)
    return apiRequest<T>(methode, chemin, corps, true)
  }

  const donnees = await lireCorps(reponse)

  if (!reponse.ok) {
    const erreur = new ApiError(reponse.status, (donnees ?? {}) as ApiErrorBody)
    if (reponse.status === 401 && !chemin.startsWith('/auth/login')) surNonAuthentifie?.()
    throw erreur
  }

  return donnees as T
}

/** Télécharge un fichier produit par l'API (export, modèle) sous le nom proposé par le serveur ; POST si un corps est fourni. */
export async function telecharger(chemin: string, nomParDefaut: string, corps?: unknown): Promise<void> {
  if (corps !== undefined) await ensureCsrfCookie()
  const reponse = await fetch(`${API_BASE}${chemin}`, {
    method: corps === undefined ? 'GET' : 'POST',
    credentials: 'include',
    headers: entetes(corps !== undefined),
    body: corps === undefined ? undefined : JSON.stringify(corps),
  })
  if (!reponse.ok) {
    const donnees = await lireCorps(reponse)
    throw new ApiError(reponse.status, (donnees ?? {}) as ApiErrorBody)
  }
  const disposition = reponse.headers.get('Content-Disposition') ?? ''
  const nom = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition)?.[1] ?? nomParDefaut
  const url = URL.createObjectURL(await reponse.blob())
  const lien = document.createElement('a')
  lien.href = url
  lien.download = decodeURIComponent(nom)
  document.body.append(lien)
  lien.click()
  lien.remove()
  URL.revokeObjectURL(url)
}

/** Construit une chaîne de requête en ignorant les valeurs vides. */
export function requete(parametres: Record<string, string | number | boolean | null | undefined>): string {
  const recherche = new URLSearchParams()
  for (const [cle, valeur] of Object.entries(parametres)) {
    if (valeur !== undefined && valeur !== null && valeur !== '' && valeur !== false) recherche.set(cle, String(valeur))
  }
  const texte = recherche.toString()
  return texte ? `?${texte}` : ''
}

export const api = {
  get: <T>(chemin: string) => apiRequest<T>('GET', chemin),
  post: <T>(chemin: string, corps?: unknown) => apiRequest<T>('POST', chemin, corps),
  put: <T>(chemin: string, corps?: unknown) => apiRequest<T>('PUT', chemin, corps),
  patch: <T>(chemin: string, corps?: unknown) => apiRequest<T>('PATCH', chemin, corps),
  delete: <T>(chemin: string) => apiRequest<T>('DELETE', chemin),
}
