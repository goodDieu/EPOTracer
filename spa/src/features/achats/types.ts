import type { CodeLibelle } from '@/lib/types'

export interface LigneAchat {
  id: string
  designation: string
  modele: { id: string; designation: string } | null
  quantite_demandee: number
  quantite_accordee: number | null
  prix_unitaire: number
  total: number
  total_accorde: number | null
  justification: string | null
  statut: CodeLibelle<'EN_ATTENTE' | 'VALIDEE' | 'AJUSTEE' | 'REFUSEE'>
  motif_refus: string | null
}

export interface ListeAchat {
  id: string
  version: number
  type: CodeLibelle<'PRINCIPALE' | 'COMPLEMENTAIRE'>
  statut: CodeLibelle<'BROUILLON' | 'SOUMISE' | 'VALIDEE' | 'AJUSTEE' | 'REJETEE'>
  projet: { id: string; titre: string; equipe: string; equipe_id: string; laboratoire: string | null; type_projet: string }
  redacteur: string | null
  agent: string | null
  soumise_le: string | null
  decidee_le: string | null
  motif_rejet: string | null
  commentaire_csaf: string | null
  total_estime: number
  total_valide: number | null
  transmise: boolean
  lignes: LigneAchat[]
  amendements: { motif: string; agent: string | null; date: string; avant: Record<string, Record<string, unknown>>; apres: Record<string, Record<string, unknown>> }[]
  permissions: { modifier: boolean; decider: boolean; transmettre: boolean }
}

export interface BudgetProjet {
  budget: number | null
  engage: number
  depense_reelle: number
  depense_ecole: number
  achats_personnels: number
  en_attente: number
  restant: number | null
  depassement: number
}

export interface LigneBudget {
  equipe: { id: string; nom: string; departement: string; type_projet: string }
  projet: { id: string; titre: string; statut: string } | null
  budget: number | null
  engage: number
  depense_reelle: number
  depense_ecole: number
  restant: number | null
  depassement: boolean
}

export interface LigneTransmission {
  id: string
  designation: string
  modele: { id: string; designation: string } | null
  quantite_accordee: number | null
  prix_unitaire_estime: number
  statut: CodeLibelle<'A_COMMANDER' | 'COMMANDEE' | 'RECUE' | 'INDISPONIBLE'>
  quantite_recue: number | null
  prix_reel_unitaire: number | null
  total_reel: number | null
  fournisseur: string | null
  commandee_le: string | null
  recue_le: string | null
  motif_indisponibilite: string | null
}

export interface Transmission {
  id: string
  date: string
  commentaire: string | null
  agent: string | null
  laboratoire: string
  liste: { id: string; version: number; type: string; total_valide: number | null }
  projet: { id: string; titre: string; equipe: string }
  lignes: LigneTransmission[]
  rapport: { total_reel: number; commentaire: string | null; date: string; responsable: string | null } | null
}
