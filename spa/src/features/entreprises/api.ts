import { api, requete } from '@/lib/api'
import type { Page } from '@/lib/types'
import type { DocumentProjet } from '@/features/suivi/types'
import type { DemandeParrainage, EvaluationProjet, Grille, ProjetDisponible, ProjetParraine } from './types'

interface Message {
  message: string
}

export const entreprisesApi = {
  disponibles: (filtres: Record<string, string | number> = {}) => api.get<Page<ProjetDisponible>>(`/entreprise/projets-disponibles${requete(filtres)}`),
  parraines: async () => (await api.get<{ data: ProjetParraine[] }>('/entreprise/projets-parraines')).data,
  documents: (page = 1) => api.get<Page<DocumentProjet>>(`/entreprise/documents${requete({ page })}`),
  demander: (projetId: string, message: string) => api.post<Message>(`/projets/${projetId}/parrainage`, { message }),
  demandes: async (statut = '') => (await api.get<{ data: DemandeParrainage[] }>(`/demandes-parrainage${requete({ statut })}`)).data,
  annuler: (id: string) => api.delete<Message>(`/demandes-parrainage/${id}`),
  decider: (id: string, decision: 'ACCEPTEE' | 'REFUSEE', motif = '') => api.post<Message>(`/demandes-parrainage/${id}/decision`, { decision, motif }),
  partager: (documentId: string) => api.put<Message>(`/documents/${documentId}/acces-entreprise`),
  retirerPartage: (documentId: string) => api.delete<Message>(`/documents/${documentId}/acces-entreprise`),
  grilles: async () => (await api.get<{ data: Grille[] }>('/grilles-evaluation')).data,
  enregistrerGrille: (id: string | null, v: { intitule: string; actif: boolean; criteres: { intitule: string; description?: string; bareme: number; poids: number }[] }) =>
    id ? api.put<Message>(`/grilles-evaluation/${id}`, v) : api.post<Message>('/grilles-evaluation', v),
  evaluations: async (projetId: string) => (await api.get<{ data: EvaluationProjet[] }>(`/projets/${projetId}/evaluations`)).data,
  evaluer: (projetId: string, v: { grille_id: string; notes: { critere_id: string; note: number; commentaire?: string }[]; commentaire: string; publier: boolean }) =>
    api.put<Message & { data: { note_globale: number | null } }>(`/projets/${projetId}/evaluation`, v),
  deposerRessource: (projetId: string, fichier: File) => {
    const corps = new FormData()
    corps.append('fichier', fichier)
    return api.post<Message>(`/projets/${projetId}/ressources-entreprise`, corps)
  },
  deposerSpecification: (sujetId: string, fichier: File) => {
    const corps = new FormData()
    corps.append('fichier', fichier)
    return api.post<Message>(`/sujets/${sujetId}/cahier-des-charges`, corps)
  },
}
