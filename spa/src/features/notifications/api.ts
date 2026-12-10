import { api, requete } from '@/lib/api'

export interface NotificationApp {
  id: string
  titre: string
  message: string
  lien: string | null
  icone: string
  categorie: 'action' | 'information'
  lue: boolean
  date: string
}

export interface PageNotifications {
  data: NotificationApp[]
  meta: { current_page: number; last_page: number; per_page: number; total: number; non_lues: number }
}

export const notificationsApi = {
  lister: (page = 1, nonLues = false) => api.get<PageNotifications>(`/notifications${requete({ page, non_lues: nonLues ? 1 : undefined, par_page: 10 })}`),
  compteur: async () => (await api.get<{ data: { non_lues: number } }>('/notifications/compteur')).data.non_lues,
  marquerLue: (id: string) => api.patch<unknown>(`/notifications/${id}/lue`),
  toutLire: () => api.post<unknown>('/notifications/tout-lire'),
}
