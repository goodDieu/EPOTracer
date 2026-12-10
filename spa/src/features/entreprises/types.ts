import type { CodeLibelle } from '@/lib/types'

export interface ProjetDisponible {
  id: string
  titre: string
  type_projet: string
  departement: string
  description: string | null
  mots_cles: string[]
  statut: string
  demande_en_attente: boolean
}

export interface DemandeParrainage {
  id: string
  projet: { id: string; titre: string; equipe: string; departement: string }
  entreprise: string
  representant: string | null
  message: string | null
  statut: CodeLibelle<'EN_ATTENTE' | 'ACCEPTEE' | 'REFUSEE' | 'ANNULEE'>
  motif_refus: string | null
  date: string
  decidee_le: string | null
  decide_par: string | null
}

export interface ProjetParraine {
  id: string
  titre: string
  type_projet: string
  departement: string
  equipe: string
  statut: CodeLibelle & { avancement: number }
  encadrants: string[]
  livrables: number
  evaluation: { statut: string; note: number | null } | null
  evaluable: boolean
  relation: string
  mes_documents: number
}

export interface Grille {
  id: string
  intitule: string
  version: string
  actif: boolean
  utilisee: boolean
  criteres: { id: string; intitule: string; description: string | null; bareme: number; poids: number }[]
}

export interface EvaluationProjet {
  id: string
  entreprise: string
  evaluateur: string | null
  statut: CodeLibelle<'BROUILLON' | 'PUBLIEE'>
  note_globale: number | null
  commentaire: string | null
  publiee_le: string | null
  grille: { id: string; intitule: string }
  notes: { critere_id: string; critere: string; bareme: number; poids: number; note: number | null; commentaire: string | null }[]
}
