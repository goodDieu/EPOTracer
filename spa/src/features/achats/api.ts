import { api, requete } from '@/lib/api'
import type { Page } from '@/lib/types'
import type { BudgetProjet, LigneBudget, ListeAchat, Transmission } from './types'

interface Donnee<T> {
  data: T
}
type Reponse<T> = Donnee<T> & { message: string }

export interface ValeursLigne {
  designation: string
  quantite_demandee: number
  prix_unitaire: number
  justification?: string
  modele_id?: string | null
}

export const achatsApi = {
  listesProjet: async (projetId: string) => (await api.get<Donnee<ListeAchat[]>>(`/projets/${projetId}/listes-achat`)).data,
  budgetProjet: async (projetId: string) => (await api.get<Donnee<BudgetProjet>>(`/projets/${projetId}/budget`)).data,
  creer: (projetId: string, type: 'PRINCIPALE' | 'COMPLEMENTAIRE') => api.post<Reponse<ListeAchat>>(`/projets/${projetId}/listes-achat`, { type }),
  lire: async (id: string) => (await api.get<Donnee<ListeAchat>>(`/listes-achat/${id}`)).data,
  supprimer: (id: string) => api.delete<{ message: string }>(`/listes-achat/${id}`),
  ajouterLigne: (id: string, v: ValeursLigne) => api.post<Reponse<ListeAchat>>(`/listes-achat/${id}/lignes`, v),
  modifierLigne: (ligneId: string, v: Partial<ValeursLigne>) => api.patch<Reponse<ListeAchat>>(`/lignes-achat/${ligneId}`, v),
  supprimerLigne: (ligneId: string) => api.delete<Reponse<ListeAchat>>(`/lignes-achat/${ligneId}`),
  soumettre: (id: string) => api.post<Reponse<ListeAchat>>(`/listes-achat/${id}/soumettre`),
  // CSAF
  file: (filtres: Record<string, string | number | boolean> = {}) => api.get<Page<ListeAchat>>(`/listes-achat${requete(filtres)}`),
  amender: (id: string, motif: string, lignes: { id: string; designation?: string; quantite_demandee?: number; prix_unitaire?: number }[]) =>
    api.put<Reponse<ListeAchat>>(`/listes-achat/${id}/amendement`, { motif, lignes }),
  valider: (id: string, lignes: { id: string; quantite_accordee: number; motif_refus?: string }[], commentaire: string) =>
    api.post<Reponse<ListeAchat>>(`/listes-achat/${id}/decision`, { decision: 'VALIDER', lignes, commentaire }),
  rejeter: (id: string, motif_rejet: string) => api.post<Reponse<ListeAchat>>(`/listes-achat/${id}/decision`, { decision: 'REJETER', motif_rejet }),
  transmettre: (id: string, commentaire: string) => api.post<Reponse<ListeAchat>>(`/listes-achat/${id}/transmission`, { commentaire }),
  budgets: async (q = '') => (await api.get<Donnee<LigneBudget[]>>(`/budgets${requete({ q })}`)).data,
  depensesDepartement: async (q = '') => (await api.get<Donnee<LigneBudget[]>>(`/departement/depenses${requete({ q })}`)).data,
  definirBudget: (equipeId: string, montant: number, motif: string) => api.put<{ message: string }>(`/equipes/${equipeId}/budget`, { montant, motif }),
  historiqueBudget: async (equipeId: string) =>
    (await api.get<Donnee<{ ancien: number | null; nouveau: number; motif: string; agent: string | null; date: string }[]>>(`/equipes/${equipeId}/budget/historique`)).data,
  rapports: (page = 1) => api.get<Page<Transmission>>(`/rapports-approvisionnement${requete({ page })}`),
}
