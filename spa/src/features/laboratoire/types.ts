import type { CodeLibelle } from '@/lib/types'

export interface Modele {
  id: string
  designation: string
  reference: string | null
  fabricant: string | null
  caracteristiques: string | null
  prix_indicatif: number | null
  mode_suivi: CodeLibelle<'UNITAIRE' | 'PAR_LOT'>
  categorie: { id: string; libelle: string }
  actif: boolean
  disponible: number
}

export interface Categorie {
  id: string
  libelle: string
  parent_id: string | null
  description: string | null
  actif: boolean
}

export interface Emplacement {
  id: string
  nom: string
  type: CodeLibelle
  description: string | null
  laboratoire: { id: string; nom: string }
  composants: number
}

export interface Composant {
  id: string
  identifiant: string
  modele: { id: string; designation: string; reference: string | null; categorie: string }
  emplacement: { id: string; nom: string; laboratoire: string } | null
  etat: CodeLibelle<'DISPONIBLE' | 'RESERVE' | 'REMIS' | 'HORS_SERVICE' | 'REBUT' | 'SORTI'>
  propriete: CodeLibelle
  origine: CodeLibelle
  proprietaire: string | null
  date_acquisition: string | null
  motif_hors_service: string | null
  impressions_etiquette: number
}

export interface Lot {
  id: string
  modele: { id: string; designation: string; reference: string | null; categorie: string }
  emplacement: { id: string; nom: string; laboratoire: string }
  quantite_totale: number
  quantite_reservee: number
  quantite_disponible: number
}

export interface Reservation {
  id: string
  designation: string | null
  identifiant: string | null
  quantite: number
  statut: CodeLibelle
  origine: 'Achat' | 'Stock'
  expire_le: string
  motif_annulation: string | null
  projet: { id: string; titre: string; equipe: string }
  etudiant: string
  date: string
  annulable: boolean
}

export interface MaterielProjet {
  laboratoire: { id: string; nom: string } | null
  reservations: Reservation[]
  remis: { id: string; composant_id: string; identifiant: string; designation: string; propriete: string; remis_le: string; restitue_le: string | null; en_cours: boolean }[]
  restitue: boolean
}

export interface LigneRemise {
  id: string
  designation: string
  identifiant: string | null
  origine: 'Achat' | 'Stock'
  quantite_attendue: number
  quantite_remise: number
  statut: CodeLibelle<'A_VERIFIER' | 'REMISE' | 'MANQUANTE' | 'ACHAT_PERSONNEL' | 'REMPLACEE'>
  commentaire: string | null
  alternatives: { id: string; description: string; prix_estime: number | null; modele: string | null; statut: CodeLibelle; repondre: boolean }[]
  verifier: boolean
  proposer: boolean
  achat_personnel: boolean
}

export interface BonRemise {
  id: string
  statut: CodeLibelle<'EN_COURS' | 'CONFIRME'>
  date: string
  confirme_le: string | null
  laboratoire: string
  responsable: string | null
  projet: { id: string; titre: string; equipe: string }
  lignes: LigneRemise[]
  membres: { id: string; nom_complet: string; a_signe: boolean }[]
  accuses: { etudiant: string; piece: string; date: string }[]
  permissions: { accuser: boolean; confirmer: boolean; deja_signe: boolean }
}

export interface ProjetATraiter {
  id: string
  titre: string
  equipe: string
  statut: CodeLibelle
  a_remettre: number
  bon_en_cours: string | null
  remis: number
  passation_confirmee: boolean
  restitue: boolean
}

export interface Inventaire {
  id: string
  laboratoire: { id: string; nom: string }
  responsable: string | null
  statut: CodeLibelle<'EN_COURS' | 'TERMINE'>
  date: string
  termine_le: string | null
  lignes: number
  comptees: number
  ecarts: number
}

export interface LigneInventaire {
  id: string
  designation: string
  identifiant: string | null
  emplacement: string
  type: 'Composant' | 'Lot'
  quantite_theorique: number
  quantite_reelle: number | null
  regularise: boolean
}

export interface Defaut {
  id: string
  composant: { id: string; identifiant: string; designation: string }
  projet: string | null
  etudiant: string
  description: string
  statut: CodeLibelle<'OUVERT' | 'TRAITE'>
  decision: string | null
  commentaire: string | null
  date: string
  traite_le: string | null
  responsable: string | null
}

export interface MaterielEmprunte {
  id: string
  identifiant: string
  designation: string
  propriete: string
  projet: { id: string; titre: string; equipe: string }
  remis_le: string
}

export interface FicheComposant extends Composant {
  historique: { projet: string; equipe: string; remis_le: string; restitue_le: string | null; statut: string }[]
}
