export type TypeProfil = 'ETUDIANT' | 'ENSEIGNANT' | 'ADMINISTRATEUR' | 'CSAF' | 'RESPONSABLE_LABORATOIRE' | 'ENTREPRISE'

export type StatutCompte = 'EN_ATTENTE_CONFIRMATION' | 'EN_ATTENTE_ACTIVATION' | 'ACTIF' | 'DESACTIVE'

export interface Utilisateur {
  id: string
  nom: string
  prenom: string
  nom_complet: string
  email: string
  telephone: string | null
  type_profil: { code: TypeProfil; libelle: string }
  statut: { code: StatutCompte; libelle: string }
  email_verifie: boolean
  doit_changer_mot_de_passe: boolean
  derniere_connexion: string | null
  chef_departement: { departement_id: string; departement: string } | null
  /** Étudiant : Département → Filière → Classe (complet dès que la classe est fixée). */
  rattachement?: RattachementEtudiant | null
  preferences?: Preferences
}

export interface Preferences {
  theme: 'clair' | 'sombre' | 'systeme'
  langue: 'fr'
  densite: 'confortable' | 'compacte'
  menu_replie: boolean
  notifications_courriel: boolean
  son_notifications: boolean
}

export interface Ressource<T> {
  data: T
}

export interface MessageApi {
  message: string
}

export interface RattachementEtudiant {
  departement: { id: string; nom: string } | null
  filiere: { id: string; nom: string } | null
  classe: { id: string; nom: string } | null
  complet: boolean
}
