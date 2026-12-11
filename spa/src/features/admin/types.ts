import type { CodeLibelle, Reference } from '@/lib/types'
import type { StatutCompte, TypeProfil } from '@/features/auth/types'

export interface Institut {
  id: string
  nom: string
  code: string
  description: string | null
  nombre_departements?: number
}

export interface Departement {
  id: string
  nom: string
  code: string
  duree_reservation_jours: number
  institut: Reference | null
  chef: { id: string; nom_complet: string; depuis: string } | null
  nombre_filieres?: number
  nombre_classes?: number
  regles?: { type_projet: 'PFA' | 'PFE'; libelle: string; taille_equipe_max: number }[]
}

export interface Filiere {
  id: string
  nom: string
  description: string | null
  departement: Reference
  nombre_classes?: number
}

export interface Classe {
  id: string
  nom: string
  departement: Reference
  filiere: Reference
}

export interface AnneeAcademique {
  id: string
  libelle: string
  date_debut: string
  date_fin: string
  statut: CodeLibelle<'PREPARATION' | 'OUVERTE' | 'CLOTUREE'>
}

export interface Laboratoire {
  id: string
  nom: string
  code: string
  description: string | null
  responsables: { id: string; nom_complet: string }[]
}

export interface Etablissement {
  nom: string
  sigle: string | null
  ministere: string | null
  secretariat: string | null
  direction: string | null
  direction_adjointe: string | null
  pays: string
  devise: string | null
  ville: string | null
  email_expediteur: string | null
  nom_expediteur: string | null
  logo_url: string | null
  annee_ouverte: string | null
}

export interface Compte {
  id: string
  nom: string
  prenom: string
  nom_complet: string
  email: string
  telephone: string | null
  type_profil: CodeLibelle<TypeProfil>
  statut: CodeLibelle<StatutCompte>
  email_verifie: boolean
  invitation_en_cours: boolean
  invitation_expiree: boolean
  invitation_expire_le: string | null
  departement: Reference | null
  est_chef_departement: boolean
  enseignant: { grade: string | null; specialite: string | null } | null
  etudiant: { ine: string | null; filiere: Reference | null; classe: Reference | null } | null
  laboratoires: Reference[] | null
  entreprise: { raison_sociale: string; poste: string | null } | null
  derniere_connexion: string | null
  cree_le: string
}

export interface EtudiantAutorise {
  id: string
  ine: string
  email: string
  institut: Reference | null
  departement: Reference
  filiere: Reference | null
  classe: Reference | null
  inscrit: boolean
  inscrit_le: string | null
  compte: { id: string; nom_complet: string } | null
}

export type StatutLigneImport = 'NOUVEAU' | 'DEJA_PRESENT' | 'DOUBLON' | 'CONFLIT' | 'INVALIDE'

export interface LigneImport {
  ligne: number
  institut: string
  departement: string
  filiere: string
  classe: string
  ine: string
  email: string
  statut: StatutLigneImport
  message: string | null
}

export interface AnalyseImport {
  id: string
  nom_fichier: string
  format: 'json' | 'csv' | 'xlsx'
  resume: {
    total: number
    nouveaux: number
    deja_presents: number
    doublons: number
    conflits: number
    invalides: number
    instituts_a_creer: string[]
    departements_a_creer: string[]
    filieres_a_creer: { departement: string; filiere: string }[]
    classes_a_creer: { departement: string; filiere: string; classe: string }[]
  }
  lignes: LigneImport[]
}

export interface EntreeJournal {
  id: number
  phrase: string
  acteur: string
  action: CodeLibelle
  objet: { type: string | null; id: string | null; libelle: string } | null
  differences: { champ: string; avant: string | null; apres: string | null }[]
  date: string
  origine: { ip: string | null; navigateur: string }
}

export interface TableauDeBordAdmin {
  comptes: {
    total: number
    par_statut: (CodeLibelle<StatutCompte> & { total: number })[]
    par_profil: (CodeLibelle<TypeProfil> & { total: number })[]
    invitations_expirees: number
  }
  en_attente: { id: string; nom_complet: string; profil: string; depuis: string }[]
  liste_officielle: { total: number; inscrits: number }
  organisation: { departements: number; departements_sans_chef: number; laboratoires: number; annee_ouverte: string | null }
  activite_recente: { id: number; phrase: string; date: string }[]
  prochaines_echeances: { libelle: string; date: string }[]
  projets: {
    par_statut: (CodeLibelle & { total: number })[]
    total: number
    depense_reelle: number
    taux_reemploi: number | null
    listes_en_attente: number
    parrainages_en_attente: number
    signalements_ouverts: number
  }
  materiel: IndicateursMateriel
}

/** Traçabilité et réemploi du matériel (indicateurs du dossier de candidature). */
export interface IndicateursMateriel {
  economies_reemploi: number
  taux_reemploi: number | null
  suivis: number
  disponibles: number
  projets_documentes: number
  plus_empruntes: { designation: string; reference: string | null; emprunts: number }[]
}

export interface ConfigurationCourriel {
  service: string
  hote: string | null
  port: number | null
  chiffrement: string
  identifiant_renseigne: boolean
  cle_renseignee: boolean
  expediteur: string
  nom_expediteur: string
  reponse: string | null
  envoi_reel: boolean
  file: EtatFileEnvoi
}

/** File d'envoi des e-mails : en attente, en échec, et activité du worker. */
export interface EtatFileEnvoi {
  en_attente: number
  echecs: number
  derniere_erreur: string | null
  dernier_echec: string | null
  dernier_passage: string | null
  actif: boolean
}

export interface ResultatTestCourriel {
  envoye: boolean
  message: string
  conseil: string | null
}
