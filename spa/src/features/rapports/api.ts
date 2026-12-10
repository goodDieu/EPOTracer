import { api, telecharger } from '@/lib/api'

export type FormatExport = 'xlsx' | 'csv' | 'pdf'

export interface ExportFichier {
  id: string
  type: { code: string; libelle: string }
  format: FormatExport
  statut: { code: 'EN_ATTENTE' | 'PRET' | 'ECHEC'; libelle: string }
  nom: string | null
  lignes: number | null
  erreur: string | null
  date: string
  termine_le: string | null
}

export const rapportsApi = {
  types: async () => (await api.get<{ data: { code: string; libelle: string; description: string }[] }>('/rapports/types')).data,
  exports: async () => (await api.get<{ data: ExportFichier[] }>('/exports')).data,
  creer: (type: string, format: FormatExport) => api.post<{ message: string; data: ExportFichier }>('/exports', { type, format }),
  telecharger: (e: ExportFichier) => telecharger(`/exports/${e.id}/telechargement`, e.nom ?? `export.${e.format}`),
}
