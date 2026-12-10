import type { StatutSujet } from './types'

export const TON_STATUT: Record<StatutSujet, 'neutral' | 'info' | 'warning' | 'success' | 'primary' | 'danger'> = {
  BROUILLON: 'neutral',
  SOUMIS: 'info',
  EN_EVALUATION: 'warning',
  DISPONIBLE: 'success',
  ATTRIBUE: 'primary',
  REFUSE: 'danger',
  RETIRE: 'neutral',
}
