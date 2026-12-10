import { api, requete, telecharger } from '@/lib/api'
import type { Option, Page } from '@/lib/types'
import type { DocumentProjet, Echeance, Passation, ProjetDetail, Rencontre, Signalement, Soutenance } from './types'

interface Donnee<T> {
  data: T
}
type Filtres = Record<string, string | number>

export interface ValeursCompteRendu {
  grandes_lignes: string
  recommandations?: string
  suggestions?: string
  remarques?: string
  constat?: string
  etat_satisfaction?: string
}

export const projetApi = {
  lire: async (id: string) => (await api.get<Donnee<ProjetDetail>>(`/projets/${id}`)).data,
  passation: async (id: string) => (await api.get<Donnee<Passation | null>>(`/projets/${id}/passation`)).data,
  deposerPassation: (
    id: string,
    v: {
      etat_prototype: string
      difficultes?: string
      pistes_amelioration?: string
    },
  ) => api.put<{ message: string }>(`/projets/${id}/passation`, v),
  confirmerPrototype: (id: string, v: { etat_prototype: string; commentaire?: string }) => api.post<{ message: string }>(`/projets/${id}/passation/confirmation`, v),
  publier: (id: string) => api.post<{ message: string }>(`/projets/${id}/publication`),
  signaler: (id: string, description: string) =>
    api.post<{ message: string }>(`/projets/${id}/signalements`, {
      description,
    }),
}

export const rencontresApi = {
  lister: (filtres: Filtres = {}) => api.get<Page<Rencontre>>(`/rencontres${requete(filtres)}`),
  planifier: (v: { projet_id: string; objet: string; forme: string; lieu?: string; date_prevue: string; enseignant_id?: string }) =>
    api.post<Donnee<Rencontre> & { message: string }>('/rencontres', v),
  reporter: (id: string, date_prevue: string, motif: string) =>
    api.patch<Donnee<Rencontre>>(`/rencontres/${id}/report`, {
      date_prevue,
      motif,
    }),
  annuler: (id: string, motif: string) => api.post<Donnee<Rencontre>>(`/rencontres/${id}/annuler`, { motif }),
  terminer: (id: string, presences: Record<string, boolean>) => api.post<Donnee<Rencontre>>(`/rencontres/${id}/terminer`, { presences }),
  enregistrerCompteRendu: (id: string, v: ValeursCompteRendu) => api.put<Donnee<Rencontre>>(`/rencontres/${id}/compte-rendu`, v),
  supprimerCompteRendu: (id: string) => api.delete<Donnee<Rencontre> & { message: string }>(`/rencontres/${id}/compte-rendu`),
  soumettreCompteRendu: (id: string) => api.post<Donnee<Rencontre>>(`/rencontres/${id}/compte-rendu/soumettre`),
  examinerCompteRendu: (id: string, decision: 'APPROUVE' | 'MODIFICATION_DEMANDEE', commentaire: string) =>
    api.post<Donnee<Rencontre>>(`/rencontres/${id}/compte-rendu/examen`, {
      decision,
      commentaire,
    }),
}

export const documentsApi = {
  lister: async (projetId: string) => (await api.get<Donnee<DocumentProjet[]>>(`/projets/${projetId}/documents`)).data,
  deposer: (projetId: string, type: string, fichier: File) => {
    const corps = new FormData()
    corps.append('type', type)
    corps.append('fichier', fichier)
    return api.post<Donnee<DocumentProjet> & { message: string }>(`/projets/${projetId}/documents`, corps)
  },
  telecharger: (d: DocumentProjet) => telecharger(`/documents/${d.id}/telechargement`, d.nom),
  supprimer: (id: string) => api.delete<null>(`/documents/${id}`),
  avis: (id: string, v: { critique: string; remarques?: string; suggestions?: string }) => api.post<Donnee<DocumentProjet>>(`/documents/${id}/avis`, v),
  rapports: (filtres: Filtres = {}) => api.get<Page<DocumentProjet>>(`/rapports${requete(filtres)}`),
}

export const soutenancesApi = {
  lister: (filtres: Filtres = {}) => api.get<Page<Soutenance>>(`/soutenances${requete(filtres)}`),
  planifier: (
    projetId: string,
    v: {
      date: string
      lieu: string
      jury: { enseignant_id: string; role: string }[]
    },
  ) => api.post<Donnee<Soutenance> & { message: string }>(`/projets/${projetId}/soutenance`, v),
  annuler: (id: string, motif: string) => api.post<Donnee<Soutenance>>(`/soutenances/${id}/annuler`, { motif }),
  resultat: (id: string, resultat: string, note: number | null) =>
    api.post<Donnee<Soutenance>>(`/soutenances/${id}/resultat`, {
      resultat,
      note,
    }),
}

export const echeancesApi = {
  lister: async () => (await api.get<Donnee<Echeance[]>>('/echeances')).data,
  fixer: (v: { nature: string; type_projet: string; date_limite: string }) => api.put<{ message: string }>('/echeances', v),
  supprimer: (id: string) => api.delete<null>(`/echeances/${id}`),
}

export const signalementsApi = {
  lister: async (statut = '') => (await api.get<Donnee<Signalement[]>>(`/signalements${requete({ statut })}`)).data,
  traiter: (id: string, reponse: string) =>
    api.post<{ message: string }>(`/signalements/${id}/traitement`, {
      reponse,
    }),
}

export const enseignantsApi = {
  lister: async () => (await api.get<Donnee<Option[]>>('/references/enseignants')).data,
}
