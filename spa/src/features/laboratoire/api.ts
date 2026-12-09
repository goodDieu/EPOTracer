import { api, apiRequest, requete, telecharger } from '@/lib/api'
import type { Option, Page } from '@/lib/types'
import type { Transmission } from '@/features/achats/types'
import type {
  FicheComposant,
  BonRemise,
  Categorie,
  Composant,
  Defaut,
  Emplacement,
  Inventaire,
  LigneInventaire,
  Lot,
  MaterielEmprunte,
  MaterielProjet,
  Modele,
  ProjetATraiter,
  Reservation,
} from './types'

interface Donnee<T> {
  data: T
}
interface Message {
  message: string
}
type Filtres = Record<string, string | number | boolean>

export const stockApi = {
  categories: async () => (await api.get<Donnee<Categorie[]>>('/stock/categories')).data,
  catalogue: (filtres: Filtres = {}) => api.get<Page<Modele>>(`/stock/catalogue${requete(filtres)}`),
  emplacements: async () => (await api.get<Donnee<Emplacement[]>>('/stock/emplacements')).data,
  composants: (filtres: Filtres = {}) => api.get<Page<Composant>>(`/stock/composants${requete(filtres)}`),
  lots: (filtres: Filtres = {}) => api.get<Page<Lot>>(`/stock/lots${requete(filtres)}`),
  laboratoires: async () => (await api.get<Donnee<Option[]>>('/references/laboratoires')).data,
  creerEmplacement: (v: { laboratoire_id: string; nom: string; type: string; description?: string }) => api.post<Message>('/stock/emplacements', v),
  enregistrerCategorie: (id: string | null, v: { libelle: string; description?: string; parent_id?: string | null }) =>
    id ? api.patch<Message>(`/stock/categories/${id}`, v) : api.post<Message>('/stock/categories', v),
  desactiverCategorie: (id: string) => api.delete<Message>(`/stock/categories/${id}`),
  enregistrerModele: (id: string | null, v: Record<string, unknown>) => (id ? api.patch<Message>(`/stock/modeles/${id}`, v) : api.post<Message>('/stock/modeles', v)),
  desactiverModele: (id: string) => api.delete<Message>(`/stock/modeles/${id}`),
  enregistrerComposants: (v: { modele_id: string; emplacement_id: string; quantite: number; identifiant?: string; origine?: string; date_acquisition?: string }) =>
    api.post<Message>('/stock/composants', v),
  importer: (fichier: File) => {
    const corps = new FormData()
    corps.append('fichier', fichier)
    return api.post<Message>('/stock/composants/import', corps)
  },
  deplacer: (id: string, emplacement_id: string) => api.patch<Message>(`/stock/composants/${id}`, { emplacement_id }),
  retirer: (id: string, motif: string) => api.post<Message>(`/stock/composants/${id}/retrait`, { motif }),
  horsService: (id: string, motif: string) => api.post<Message>(`/stock/composants/${id}/hors-service`, { motif }),
  etiquettes: (ids: string[]) => telecharger('/stock/etiquettes', 'etiquettes.pdf', { ids }),
  modeleImport: () => telecharger('/stock/composants/modele-import', 'modele-import-composants.csv'),
  entreeLot: (v: { modele_id: string; emplacement_id: string; quantite: number; motif?: string }) => api.post<Message>('/stock/lots', v),
  ajusterLot: (id: string, delta: number, motif: string) => api.post<Message>(`/stock/lots/${id}/ajustement`, { delta, motif }),
  signalerDefaut: (composantId: string, description: string) => api.post<Message>(`/stock/composants/${composantId}/defauts`, { description }),
  similaire: async (projetId: string) =>
    (
      await api.get<Donnee<{ modele_id: string; designation: string; reference: string | null; projets: number; utilisations: number; disponible: number }[]>>(
        `/projets/${projetId}/materiel-similaire`,
      )
    ).data,
  parIdentifiant: async (identifiant: string) => (await api.get<Donnee<FicheComposant>>(`/stock/composants/identifiant/${encodeURIComponent(identifiant.trim())}`)).data,
  fiche: async (id: string) => (await api.get<Donnee<FicheComposant>>(`/stock/composants/${id}`)).data,
  disponible: async (projetId: string, q = '') =>
    await api.get<{ data: { composants: Composant[]; lots: Lot[] }; meta: { laboratoire: string | null } }>(`/projets/${projetId}/stock-disponible${requete({ q })}`),
}

export const laboApi = {
  inventaires: async () => (await api.get<Donnee<Inventaire[]>>('/inventaires')).data,
  inventaire: async (id: string) => (await api.get<Donnee<{ id: string; laboratoire: string; statut: Inventaire['statut']; date: string; lignes: LigneInventaire[] }>>(`/inventaires/${id}`)).data,
  demarrer: (laboratoire_id: string) => api.post<Message & { data: { id: string } }>('/inventaires', { laboratoire_id }),
  compter: (id: string, ligne: string, quantite_reelle: number | null) => api.put<Message>(`/inventaires/${id}/lignes/${ligne}`, { quantite_reelle }),
  cloturer: (id: string) => api.post<Message>(`/inventaires/${id}/cloture`),
  defauts: async (statut = '') => (await api.get<Donnee<Defaut[]>>(`/defauts${requete({ statut })}`)).data,
  deciderDefaut: (id: string, decision: string, commentaire: string) => api.post<Message>(`/defauts/${id}/decision`, { decision, commentaire }),
  approvisionnements: (filtres: Filtres = {}) => api.get<Page<Transmission>>(`/approvisionnements${requete(filtres)}`),
  ligneAppro: (id: string, v: Record<string, unknown>) => api.patch<Message>(`/lignes-approvisionnement/${id}`, v),
  rapport: (id: string, commentaire: string) => api.post<Message>(`/approvisionnements/${id}/rapport`, { commentaire }),
}

export const materielApi = {
  projet: async (projetId: string) => (await api.get<Donnee<MaterielProjet>>(`/projets/${projetId}/materiel`)).data,
  reserver: (projetId: string, v: { composant_id?: string; lot_id?: string; quantite: number }) => api.post<Message>(`/projets/${projetId}/reservations`, v),
  annuler: (id: string, motif?: string) => apiRequest<Message>('DELETE', `/reservations/${id}`, motif ? { motif } : undefined),
  reservations: (filtres: Filtres = {}) => api.get<Page<Reservation>>(`/reservations${requete(filtres)}`),
  finExploration: (projetId: string) => api.post<Message>(`/projets/${projetId}/fin-exploration`),
  aucunAchat: (projetId: string, motif: string) => api.post<Message>(`/projets/${projetId}/aucun-achat`, { motif }),
  affecterLaboratoire: (projetId: string, laboratoire_id: string) => api.put<Message>(`/projets/${projetId}/laboratoire`, { laboratoire_id }),
  emprunte: async () => (await api.get<Donnee<MaterielEmprunte[]>>('/materiel-emprunte')).data,
}

export const remisesApi = {
  lister: (filtres: Filtres = {}) => api.get<Page<BonRemise>>(`/remises${requete(filtres)}`),
  aTraiter: async () => (await api.get<Donnee<ProjetATraiter[]>>('/remises/a-traiter')).data,
  lire: async (id: string) => (await api.get<Donnee<BonRemise>>(`/remises/${id}`)).data,
  preparer: (projetId: string) => api.post<Message & Donnee<BonRemise>>(`/projets/${projetId}/remise`),
  verifier: (ligneId: string, statut: 'REMISE' | 'MANQUANTE', quantite_remise: number, commentaire: string) =>
    api.patch<Message & Donnee<BonRemise>>(`/lignes-remise/${ligneId}`, { statut, quantite_remise, commentaire }),
  proposer: (ligneId: string, v: { modele_id?: string; description: string; prix_estime?: number }) => api.post<Message & Donnee<BonRemise>>(`/lignes-remise/${ligneId}/alternatives`, v),
  repondre: (alternativeId: string, decision: 'ACCEPTEE' | 'REFUSEE') => api.post<Message & Donnee<BonRemise>>(`/alternatives/${alternativeId}/reponse`, { decision }),
  achatPersonnel: (ligneId: string, designation: string, prix_declare: number) => api.post<Message & Donnee<BonRemise>>(`/lignes-remise/${ligneId}/achat-personnel`, { designation, prix_declare }),
  accuser: (bonId: string, type_piece: string, reference_piece: string) => api.post<Message & Donnee<BonRemise>>(`/remises/${bonId}/accuse`, { type_piece, reference_piece }),
  confirmer: (bonId: string) => api.post<Message & Donnee<BonRemise>>(`/remises/${bonId}/confirmation`),
  restituer: (projetId: string, lignes: { affectation_id: string; etat: string; decision: string; commentaire?: string }[], commentaire: string) =>
    api.post<Message>(`/projets/${projetId}/restitution`, { lignes, commentaire }),
}
