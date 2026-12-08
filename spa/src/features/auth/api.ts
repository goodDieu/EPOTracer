import { api, ApiError } from '@/lib/api'
import type { MessageApi, Ressource, Utilisateur } from './types'

export const authApi = {
  /** Renvoie l'utilisateur connecté, ou null si aucune session. */
  async me(): Promise<Utilisateur | null> {
    try {
      return (await api.get<Ressource<Utilisateur>>('/me')).data
    } catch (erreur) {
      if (erreur instanceof ApiError && erreur.status === 401) return null
      throw erreur
    }
  },
  login: async (email: string, password: string) => (await api.post<Ressource<Utilisateur>>('/auth/login', { email, password })).data,
  logout: () => api.post<MessageApi>('/auth/logout'),
  forgotPassword: (email: string) => api.post<MessageApi>('/auth/forgot-password', { email }),
  resetPassword: (donnees: { email: string; token: string; password: string; password_confirmation: string }) =>
    api.post<MessageApi>('/auth/reset-password', donnees),
  changePassword: async (donnees: { current_password: string; password: string; password_confirmation: string }) =>
    (await api.put<Ressource<Utilisateur>>('/me/password', donnees)).data,
  resendVerification: (email: string) => api.post<MessageApi>('/auth/email/resend', { email }),
}
