import type { Projet } from '@/features/sujets/types'
import type { CodeLibelle } from '@/lib/types'

export interface Personne {
  id: string
  nom_complet: string
}

export interface VersionCompteRendu {
  version: number
  soumis_le: string
  redacteur: string | null
  decision: string | null
  commentaire_enseignant: string | null
  examinateur: string | null
  grandes_lignes: string
}

export interface CompteRendu {
  statut: CodeLibelle<'BROUILLON' | 'SOUMIS' | 'APPROUVE' | 'MODIFICATION_DEMANDEE'>
  revision: number
  grandes_lignes: string | null
  recommandations: string | null
  suggestions: string | null
  remarques: string | null
  constat: string | null
  etat_satisfaction: CodeLibelle | null
  commentaire_enseignant: string | null
  redacteur: string | null
  modifie_le: string
  versions: VersionCompteRendu[]
}

export interface Rencontre {
  id: string
  objet: string
  forme: CodeLibelle<'PRESENTIEL' | 'EN_LIGNE'>
  lieu: string | null
  statut: CodeLibelle<'PLANIFIEE' | 'REPORTEE' | 'TERMINEE' | 'ANNULEE'>
  date_prevue: string
  date_initiale: string
  date_effective: string | null
  motif_report: string | null
  motif_annulation: string | null
  projet: { id: string; titre: string; equipe: string }
  enseignant: Personne
  demandee_par: string | null
  participants: (Personne & { present: boolean | null })[]
  compte_rendu: CompteRendu | null
  permissions: {
    reporter: boolean
    annuler: boolean
    terminer: boolean
    rediger: boolean
    examiner: boolean
  }
}

export interface AvisDocument {
  enseignant: string
  critique: string
  remarques: string | null
  suggestions: string | null
  date: string
  moi: boolean
}

export interface DocumentProjet {
  id: string
  nom: string
  type: CodeLibelle
  format: string
  taille: number
  depose_par: string | null
  depose_le: string
  projet: { id: string; titre: string; equipe: string }
  avis: AvisDocument[]
  supprimable: boolean
  partage_entreprise: boolean
}

export interface Soutenance {
  id: string
  date: string
  lieu: string
  statut: CodeLibelle<'PLANIFIEE' | 'TENUE' | 'ANNULEE'>
  motif_annulation: string | null
  resultat: string | null
  note: number | null
  projet: { id: string; titre: string; equipe: string; type_projet: string }
  jury: (Personne & { role: CodeLibelle })[]
}

export interface Echeance {
  id: string
  nature: CodeLibelle
  type_projet: string
  date_limite: string
  departement: string
  depassee: boolean
}

export interface Passation {
  etat_prototype: CodeLibelle
  difficultes: string | null
  pistes_amelioration: string | null
  statut: CodeLibelle
  etat_confirme: CodeLibelle | null
  commentaire_enseignant: string | null
  redacteur: string | null
  confirmeur: string | null
  confirme_le: string | null
}

export interface Signalement {
  id: string
  projet: { id: string; titre: string }
  auteur: string | null
  description: string
  statut: CodeLibelle<'OUVERT' | 'TRAITE'>
  reponse: string | null
  date: string
}

export interface ProjetDetail extends Projet {
  aucun_achat_necessaire: boolean
  historique: {
    date: string
    auteur: string | null
    etat: string
    commentaire: string | null
  }[]
  permissions: {
    piloter: boolean
    contribuer: boolean
    encadrer: boolean
    diriger: boolean
  }
}
