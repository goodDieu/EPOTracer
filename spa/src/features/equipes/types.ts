import type { CodeLibelle, Reference } from '@/lib/types'

export interface MembreEquipe {
  id: string
  utilisateur_id: string
  nom_complet: string
  prenom: string
  nom: string
  role: { code: 'CHEF' | 'MEMBRE' | null; libelle: string | null }
  depuis: string
  moi: boolean
}

export interface Equipe {
  id: string
  nom: string
  type_projet: CodeLibelle<'PFA' | 'PFE'>
  statut: CodeLibelle<'ACTIVE' | 'DISSOUTE'>
  annee: string
  departement: Reference
  classe: (Reference & { filiere: string }) | null
  chef: { id: string; nom_complet: string } | null
  membres: MembreEquipe[]
  invitations: { id: string; nom_complet: string; envoyee_le: string }[]
  encadrants: { id: string; nom_complet: string; role: string }[]
  sujet: { id: string; titre: string } | null
  taille_max: number
  places_restantes: number
  cree_le: string
  je_suis_chef: boolean
}

export interface InvitationRecue {
  id: string
  equipe: { id: string; nom: string; type_projet: string; classe: string | null; membres: string[] }
  invite_par: string | null
  envoyee_le: string
}

export interface TableauDeBordPersonnel {
  etat_projets: {
    statut: 'SANS_EQUIPE' | 'INVITATION' | 'EQUIPE_FORMEE'
    equipe: { id: string; nom: string; membres: number; chef: string | null; type_projet: string } | null
    invitations_en_attente: number
    projet: { id: string; titre: string; statut: string; avancement: number } | null
  }
  taux_reemploi: number | null
  depense_reelle: number | null
  economies_reemploi: number | null
  plus_empruntes: { designation: string; reference: string | null; emprunts: number }[]
  cartes_metier: Partial<
    Record<
      | 'listes_a_traiter'
      | 'listes_a_transmettre'
      | 'budget_alloue'
      | 'composants_disponibles'
      | 'composants_suivis'
      | 'materiel_remis'
      | 'approvisionnements_en_cours'
      | 'defauts_ouverts'
      | 'sujets_proposes'
      | 'projets_parraines'
      | 'demandes_en_attente'
      | 'livrables_partages'
      | 'evaluations_a_faire',
      number
    >
  >
  rencontres: { a_venir: number; passees: number; prochaine: string | null } | null
  activite_recente: { id: number; phrase: string; date: string }[]
  prochaines_echeances: { libelle: string; date: string; type: 'echeance' | 'rencontre' | 'soutenance'; lien: string | null }[]
}
