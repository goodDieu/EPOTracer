import { api, requete } from '@/lib/api'
import type { Option, Page } from '@/lib/types'
import type { AnalyseImport, ConfigurationCourriel, EtatFileEnvoi, ResultatTestCourriel, AnneeAcademique, Classe, Compte, Departement, EntreeJournal, Etablissement, EtudiantAutorise, Filiere, Institut, Laboratoire, TableauDeBordAdmin } from './types'

type Filtres = Record<string, string | number | boolean | null | undefined>
interface Donnee<T> {
  data: T
}
interface AvecMessage<T> extends Donnee<T> {
  message?: string
}

/** CRUD générique d'une ressource d'administration. */
function ressource<T, Entree = Partial<T>>(chemin: string) {
  return {
    lister: (filtres: Filtres = {}) => api.get<Page<T>>(`${chemin}${requete(filtres)}`),
    creer: async (donnees: Entree) => (await api.post<Donnee<T>>(chemin, donnees)).data,
    modifier: async (id: string, donnees: Entree) => (await api.patch<Donnee<T>>(`${chemin}/${id}`, donnees)).data,
    supprimer: (id: string) => api.delete<null>(`${chemin}/${id}`),
  }
}

export const adminApi = {
  tableauDeBord: async () => (await api.get<Donnee<TableauDeBordAdmin>>('/admin/tableau-de-bord')).data,

  etablissement: async () => (await api.get<Donnee<Etablissement>>('/etablissement')).data,
  configurationCourriel: async () => (await api.get<Donnee<ConfigurationCourriel>>('/admin/courriel')).data,
  relancerCourriels: async () => (await api.post<Donnee<EtatFileEnvoi> & { message: string }>('/admin/courriel/relancer')),
  testerCourriel: async (destinataire: string) => (await api.post<Donnee<ResultatTestCourriel>>('/admin/courriel/test', { destinataire })).data,
  modifierEtablissement: async (donnees: Partial<Etablissement>) => (await api.put<Donnee<Etablissement>>('/admin/etablissement', donnees)).data,
  televerserLogo: async (fichier: File) => {
    const formulaire = new FormData()
    formulaire.append('logo', fichier)
    return (await api.post<Donnee<Etablissement>>('/admin/etablissement/logo', formulaire)).data
  },

  instituts: ressource<Institut>('/admin/instituts'),
  departements: {
    ...ressource<Departement, Record<string, unknown>>('/admin/departements'),
    regles: async (id: string, regles: { type_projet: string; taille_equipe_max: number }[]) => (await api.put<Donnee<Departement>>(`/admin/departements/${id}/regles`, { regles })).data,
    designerChef: async (id: string, enseignant_id: string, date_debut?: string) => (await api.put<Donnee<Departement>>(`/admin/departements/${id}/chef`, { enseignant_id, date_debut })).data,
  },
  filieres: ressource<Filiere, Record<string, unknown>>('/admin/filieres'),
  classes: ressource<Classe, Record<string, unknown>>('/admin/classes'),
  laboratoires: {
    ...ressource<Laboratoire, Record<string, unknown>>('/admin/laboratoires'),
    affecterResponsables: async (id: string, responsable_ids: string[]) => (await api.put<Donnee<Laboratoire>>(`/admin/laboratoires/${id}/responsables`, { responsable_ids })).data,
  },
  annees: {
    ...ressource<AnneeAcademique, Record<string, unknown>>('/admin/annees-academiques'),
    ouvrir: async (id: string) => (await api.post<Donnee<AnneeAcademique>>(`/admin/annees-academiques/${id}/ouvrir`)).data,
    cloturer: async (id: string) => (await api.post<Donnee<AnneeAcademique>>(`/admin/annees-academiques/${id}/cloturer`)).data,
  },

  comptes: {
    ...ressource<Compte, Record<string, unknown>>('/admin/comptes'),
    compteurs: async () => (await api.get<Donnee<Record<string, number>>>('/admin/comptes/compteurs')).data,
    creer: (donnees: Record<string, unknown>) => api.post<AvecMessage<Compte>>('/admin/comptes', donnees),
    changerStatut: async (id: string, statut: 'ACTIF' | 'DESACTIVE') => (await api.patch<Donnee<Compte>>(`/admin/comptes/${id}/statut`, { statut })).data,
    renvoyerInvitation: (id: string) => api.post<AvecMessage<Compte>>(`/admin/comptes/${id}/invitation`),
  },

  listeOfficielle: {
    ...ressource<EtudiantAutorise, Record<string, unknown>>('/admin/etudiants-autorises'),
    lister: (filtres: Filtres = {}) => api.get<Page<EtudiantAutorise> & { statistiques: { total: number; inscrits: number } }>(`/admin/etudiants-autorises${requete(filtres)}`),
    analyser: async (fichier: File) => {
      const formulaire = new FormData()
      formulaire.append('fichier', fichier)
      return (await api.post<Donnee<AnalyseImport>>('/admin/etudiants-autorises/imports', formulaire)).data
    },
    confirmer: (id: string) =>
      api.post<AvecMessage<{ ajoutes: number; ignores: number; comptes_actives: number; departements_crees: number; filieres_creees: number; classes_creees: number }>>(`/admin/etudiants-autorises/imports/${id}/confirmer`),
    annuler: (id: string) => api.delete<null>(`/admin/etudiants-autorises/imports/${id}`),
  },

  journal: {
    lister: (filtres: Filtres) => api.get<Page<EntreeJournal>>(`/admin/journal-audit${requete(filtres)}`),
    filtres: async () => (await api.get<Donnee<{ actions: Option[] | { code: string; libelle: string }[]; objets: string[] }>>('/admin/journal-audit/filtres')).data,
  },

  personnes: async (profil: string, departement_id?: string) => (await api.get<Donnee<Option[]>>(`/admin/references/personnes${requete({ profil, departement_id })}`)).data,
}

export const referencesApi = {
  departements: async () => (await api.get<Donnee<Option[]>>('/references/departements')).data,
  instituts: async () => (await api.get<Donnee<Option[]>>('/references/instituts')).data,
  filieres: async (departement_id?: string) => (await api.get<Donnee<Option[]>>(`/references/filieres${requete({ departement_id })}`)).data,
  classes: async (filtre: { departement_id?: string | undefined; filiere_id?: string | undefined }) =>
    (await api.get<Donnee<Option[]>>(`/references/classes${requete(filtre)}`)).data,
  laboratoires: async () => (await api.get<Donnee<Option[]>>('/references/laboratoires')).data,
}
