import type { CodeLibelle } from '@/lib/types'

export type StatutSujet = 'BROUILLON' | 'SOUMIS' | 'EN_EVALUATION' | 'DISPONIBLE' | 'ATTRIBUE' | 'REFUSE' | 'RETIRE'

export interface Fiche {
  auteurs: string[]
  description: string | null
  objectif_general: string | null
  objectifs_specifiques: string[]
  taches: string[]
  mots_cles: string[]
  niveau_etude: CodeLibelle | null
  filiere: { id: string; nom: string } | null
  competences: string | null
  bibliographies: string[]
}

export interface Sujet {
  id: string
  titre: string
  origine: CodeLibelle<'ENSEIGNANT' | 'ETUDIANTS' | 'ENTREPRISE'>
  statut: CodeLibelle<StatutSujet>
  type_projet: CodeLibelle<'PFA' | 'PFE'>
  nature: CodeLibelle<'ACADEMIQUE' | 'ENTREPRISE'>
  departement: { id: string; nom: string; institut: string | null }
  version: number
  motif_refus: string | null
  fiche: Fiche
  encadrants: { id: string; nom_complet: string; role: CodeLibelle<'ENCADRANT' | 'CO_ENCADRANT'> }[]
  equipe: { id: string; nom: string } | null
  projet_source: { id: string; titre: string } | null
  avis?: { enseignant: string; sens: CodeLibelle<'FAVORABLE' | 'RESERVE' | 'DEFAVORABLE'>; commentaire: string | null; date: string }[]
  soumis_le: string | null
  modifie_le: string
  specification: { nom: string } | null
  permissions: { modifier: boolean; soumettre: boolean; evaluer: boolean; encadrer: boolean; choisir: boolean; specification: boolean } | null
}

export interface EvenementHistorique {
  type: 'etat' | 'version'
  date: string
  auteur: string | null
  titre: string
  commentaire: string | null
  differences: { champ: string; avant: string; apres: string }[]
}

export interface Projet {
  id: string
  titre: string
  statut: CodeLibelle & { avancement: number }
  type_projet: CodeLibelle
  mode_affectation: CodeLibelle
  annee: string
  departement: { id: string; nom: string }
  equipe: { id: string; nom: string; classe: string | null; membres: { id: string; nom_complet: string; role: string | null }[] }
  sujet: { id: string; origine: string }
  encadrants: { id: string; nom_complet: string; role: string }[]
  laboratoire: { id: string; nom: string } | null
  entreprise: string | null
  projet_source: { id: string; titre: string } | null
  date_affectation: string
  publie_base_connaissances: boolean
}

/** Valeurs éditables de la fiche (formulaire). */
export interface ValeursFiche {
  titre: string
  type_projet: 'PFA' | 'PFE'
  nature: 'ACADEMIQUE' | 'ENTREPRISE'
  description: string
  objectif_general: string
  objectifs_specifiques: string[]
  taches: string[]
  mots_cles: string[]
  niveau_etude: string
  filiere_id: string
  competences: string
  bibliographies: string[]
  departement_id?: string
}

export const NIVEAUX = [
  { value: 'LICENCE_1', label: 'Licence 1' },
  { value: 'LICENCE_2', label: 'Licence 2' },
  { value: 'LICENCE_3', label: 'Licence 3' },
  { value: 'CYCLE_INGENIEUR_1', label: 'Première année – Cycle Ingénieur' },
  { value: 'CYCLE_INGENIEUR_2', label: 'Deuxième année – Cycle Ingénieur' },
  { value: 'CYCLE_INGENIEUR_3', label: 'Troisième année – Cycle Ingénieur' },
  { value: 'MASTER_1', label: 'Master 1' },
  { value: 'MASTER_2', label: 'Master 2' },
]

/** Sujets et projets publiés proches, avec la raison du rapprochement. */
export interface Similaires {
  sujets: { id: string; titre: string; statut: { code: string; libelle: string }; departement: string | null; raisons: string[] }[]
  projets: { id: string; nature?: 'PROJET' | 'ARCHIVE'; titre: string; annee: string | null; departement?: string | null; raisons: string[] }[]
}
