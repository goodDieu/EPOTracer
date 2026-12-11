import type { Option } from '@/lib/types'

export interface CodeLibelle {
  code: string
  libelle: string
}

/** Élément de la base de connaissances : projet publié d'EPOTracer ou archive publiée. */
export interface ElementBase {
  id: string
  nature: 'PROJET' | 'ARCHIVE'
  titre: string
  annee: string
  departement: { id: string; nom: string }
  type_projet: string | null
  etat_prototype: CodeLibelle | null
  mots_cles: string[]
  resume: string | null
}

export interface PageBase {
  data: ElementBase[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
  filtres: { annees: string[]; departements: { id: string; nom: string }[]; mon_departement: string | null }
}

export interface Ressource {
  id: string
  type: 'FICHIER' | 'LIEN'
  libelle: string
  url: string | null
  format_mime: string | null
  taille_octets: number | null
  ajoute_par: string | null
  ajoute_le: string
  supprimable: boolean
}

export interface Archive {
  id: string
  nature: 'ARCHIVE'
  titre: string
  annee: string
  reference: string | null
  departement: { id: string; nom: string }
  filiere: { id: string; nom: string }
  classe: string | null
  type_projet: CodeLibelle | null
  resume: string
  objectifs: string | null
  resultats: string | null
  etat_prototype: CodeLibelle | null
  difficultes: string | null
  pistes_amelioration: string | null
  mots_cles: string[]
  etudiants: string[]
  encadrants: string[]
  encadrants_comptes: { id: string; nom_complet: string }[]
  entreprise: string | null
  materiel: { designation: string; modele_id?: string | null }[]
  publie: boolean
  publie_le: string | null
  supprime: boolean
  completude: { rubriques_manquantes: string[]; pourcentage: number }
  ressources: Ressource[]
  permissions: { modifier: boolean; completer: boolean }
  mis_a_jour_le: string
}

export interface ValeursArchive {
  departement_id: string
  filiere_id: string
  classe: string
  annee: string
  type_projet: string
  reference: string
  titre: string
  resume: string
  objectifs: string
  resultats: string
  etat_prototype: string
  difficultes: string
  pistes_amelioration: string
  mots_cles: string[]
  etudiants: string[]
  encadrants: string[]
  encadrants_comptes: string[]
  entreprise: string
  materiel: string[]
}

export interface LigneImport {
  ligne: number
  titre: string
  annee: string
  departement: string
  filiere: string
  statut: 'VALIDE' | 'ERREUR' | 'DOUBLON'
  erreurs: string[]
}

export interface AnalyseImport {
  id: string
  nom_fichier: string
  resume: { total: number; valides: number; erreurs: number; doublons: number }
  lignes: LigneImport[]
}

export interface RessourcesProjet {
  ressources: Ressource[]
  difficultes_complement: string | null
  pistes_complement: string | null
  peut_completer: boolean
}

export type { Option }

export const RUBRIQUES: Record<string, string> = {
  mots_cles: 'Mots clés',
  etudiants: 'Étudiants',
  etat_prototype: 'État du prototype',
  difficultes: 'Difficultés rencontrées',
  pistes_amelioration: "Pistes d'amélioration",
  ressources: 'Ressources',
}

export const ETATS_PROTOTYPE = [
  { value: 'FONCTIONNEL', label: 'Fonctionnel' },
  { value: 'PARTIEL', label: 'Partiellement fonctionnel' },
  { value: 'NON_FONCTIONNEL', label: 'Non fonctionnel' },
]

export const TYPES_PROJET = [
  { value: 'PFA', label: "Projet de fin d'année (PFA)" },
  { value: 'PFE', label: "Projet de fin d'études (PFE)" },
]
