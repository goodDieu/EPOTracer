import { api } from '@/lib/api'
import type { Preferences, Utilisateur } from '@/features/auth/types'

export interface SessionOuverte {
  id: string
  appareil: string
  adresse_ip: string | null
  derniere_activite: string
  actuelle: boolean
}

export const compteApi = {
  preferences: async () => (await api.get<{ data: Preferences }>('/me/preferences')).data,
  enregistrerPreferences: (v: Partial<Preferences>) => api.put<{ message: string; data: Preferences }>('/me/preferences', v),
  sessions: async () => (await api.get<{ data: SessionOuverte[] }>('/me/sessions')).data,
  fermerSession: (id: string) => api.delete<{ message: string }>(`/me/sessions/${id}`),
  fermerAutres: () => api.delete<{ message: string }>('/me/sessions'),
  modifierProfil: (v: { nom?: string; prenom?: string; telephone?: string | null; departement_id?: string | null; filiere_id?: string | null; classe_id?: string | null }) => api.patch<{ data: Utilisateur }>('/me', v),
}
