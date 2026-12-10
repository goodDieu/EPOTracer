import { api, requete, telecharger } from '@/lib/api'
import type { Page } from '@/lib/types'
import type { EvenementHistorique, Projet, Similaires, Sujet, ValeursFiche } from './types'

interface Donnee<T> {
  data: T
}

export type Portee = 'catalogue' | 'miens' | 'departement' | 'evaluation' | 'tous'

export const sujetsApi = {
  lister: (portee: Portee, filtres: Record<string, string | number> = {}) => api.get<Page<Sujet>>(`/sujets${requete({ portee, ...filtres })}`),
  lire: async (id: string) => (await api.get<Donnee<Sujet>>(`/sujets/${id}`)).data,
  creer: async (valeurs: Partial<ValeursFiche> & { projet_source_id?: string }) => (await api.post<Donnee<Sujet>>('/sujets', valeurs)).data,
  enregistrer: async (id: string, valeurs: Partial<ValeursFiche>) => (await api.patch<Donnee<Sujet>>(`/sujets/${id}`, valeurs)).data,
  soumettre: (id: string) => api.post<Donnee<Sujet> & { message?: string }>(`/sujets/${id}/soumettre`),
  retirer: (id: string) => api.delete<Donnee<Sujet> | null>(`/sujets/${id}`),
  similaires: async (texte: { titre: string; description?: string; mots_cles?: string[]; exclure?: string }) => {
    const p = new URLSearchParams({ titre: texte.titre, description: (texte.description ?? '').slice(0, 1000) })
    if (texte.exclure) p.set('exclure', texte.exclure)
    for (const m of texte.mots_cles ?? []) if (m.trim()) p.append('mots_cles[]', m.trim())
    return (await api.get<Donnee<Similaires>>(`/sujets/similaires?${p.toString()}`)).data
  },
  similairesDuSujet: async (id: string) => (await api.get<Donnee<Similaires>>(`/sujets/${id}/similaires`)).data,
  historique: async (id: string) => (await api.get<Donnee<EvenementHistorique[]>>(`/sujets/${id}/historique`)).data,
  exporter: (id: string, format: 'pdf' | 'docx', nom: string) => telecharger(`/sujets/${id}/export/${format}`, `${nom}.${format}`),
  choisir: (id: string) => api.post<{ message: string }>(`/sujets/${id}/choisir`),
  ouvrirEvaluation: async (id: string) => (await api.post<Donnee<Sujet>>(`/sujets/${id}/evaluation`)).data,
  avis: async (id: string, sens: string, commentaire: string) => (await api.post<Donnee<Sujet>>(`/sujets/${id}/avis`, { sens, commentaire })).data,
  decider: async (id: string, decision: 'ACCEPTEE' | 'REFUSEE', motif?: string) => (await api.post<Donnee<Sujet>>(`/sujets/${id}/decision`, { decision, motif })).data,
  affecter: (id: string, equipe_id: string, motif: string) => api.post<{ message: string }>(`/sujets/${id}/affectation-exceptionnelle`, { equipe_id, motif }),
  encadrer: async (id: string, role: 'ENCADRANT' | 'CO_ENCADRANT') => (await api.post<Donnee<Sujet>>(`/sujets/${id}/encadrement`, { role })).data,
  retirerEncadrement: async (id: string) => (await api.delete<Donnee<Sujet>>(`/sujets/${id}/encadrement`)).data,
  designerEncadrant: async (id: string, enseignant_id: string, role: string) => (await api.put<Donnee<Sujet>>(`/sujets/${id}/encadrants`, { enseignant_id, role })).data,
}

export const projetsApi = {
  lister: (filtres: Record<string, string | number> = {}) => api.get<Page<Projet>>(`/projets${requete(filtres)}`),
  anterieurs: (filtres: Record<string, string | number> = {}) => api.get<Page<Projet>>(`/projets/anterieurs${requete(filtres)}`),
}
