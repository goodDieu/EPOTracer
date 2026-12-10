import type { StatutCompte, TypeProfil } from '@/features/auth/types'

export const PROFILS: { value: TypeProfil; label: string }[] = [
  { value: 'ETUDIANT', label: 'Étudiant' },
  { value: 'ENSEIGNANT', label: 'Enseignant' },
  { value: 'ADMINISTRATEUR', label: 'Administrateur' },
  { value: 'CSAF', label: 'CSAF' },
  { value: 'RESPONSABLE_LABORATOIRE', label: 'Responsable de laboratoire' },
  { value: 'ENTREPRISE', label: 'Entreprise' },
]

export const STATUTS: { value: StatutCompte; label: string }[] = [
  { value: 'ACTIF', label: 'Actif' },
  { value: 'EN_ATTENTE_ACTIVATION', label: "En attente d'activation" },
  { value: 'EN_ATTENTE_CONFIRMATION', label: 'En attente de confirmation' },
  { value: 'DESACTIVE', label: 'Désactivé' },
]

const TONS_STATUT = {
  ACTIF: 'success',
  EN_ATTENTE_ACTIVATION: 'warning',
  EN_ATTENTE_CONFIRMATION: 'info',
  DESACTIVE: 'neutral',
} as const satisfies Record<StatutCompte, 'success' | 'warning' | 'info' | 'neutral'>

export const tonStatut = (statut: StatutCompte) => TONS_STATUT[statut]
