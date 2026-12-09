import { api, requete } from '@/lib/api'
import type { Option, Page } from '@/lib/types'
import type { Equipe, InvitationRecue, TableauDeBordPersonnel } from './types'

interface Donnee<T> {
  data: T
}
interface AvecMessage<T> extends Donnee<T> {
  message?: string
}

export const equipesApi = {
  mesEquipes: async () => (await api.get<Donnee<Equipe[]>>('/equipes')).data,
  creer: (nom: string, type_projet: string) => api.post<AvecMessage<Equipe>>('/equipes', { nom, type_projet }),
  renommer: async (id: string, nom: string) => (await api.patch<Donnee<Equipe>>(`/equipes/${id}`, { nom })).data,
  dissoudre: (id: string) => api.delete<null>(`/equipes/${id}`),
  designerChef: async (id: string, membre_id: string) => (await api.put<Donnee<Equipe>>(`/equipes/${id}/chef`, { membre_id })).data,
  invitables: async (id: string, q: string) => (await api.get<Donnee<Option[]>>(`/equipes/${id}/invitables${requete({ q })}`)).data,
  inviter: (id: string, etudiant_id: string) => api.post<AvecMessage<Equipe>>(`/equipes/${id}/invitations`, { etudiant_id }),
  annulerInvitation: (id: string, membre: string) => api.delete<Donnee<Equipe>>(`/equipes/${id}/invitations/${membre}`),
  retirer: (id: string, membre: string) => api.delete<Donnee<Equipe>>(`/equipes/${id}/membres/${membre}`),
  quitter: (id: string) => api.post<null>(`/equipes/${id}/quitter`),
  invitations: async () => (await api.get<Donnee<InvitationRecue[]>>('/invitations')).data,
  repondre: (id: string, accepter: boolean) => api.post<{ message: string }>(`/invitations/${id}/reponse`, { accepter }),
  departement: (filtres: Record<string, string | number>) => api.get<Page<Equipe>>(`/equipes/departement${requete(filtres)}`),
  tableauDeBord: async () => (await api.get<Donnee<TableauDeBordPersonnel>>('/me/tableau-de-bord')).data,
}
