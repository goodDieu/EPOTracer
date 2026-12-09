import { Construction } from 'lucide-react'
import { useLocation } from 'react-router'
import { Card, EmptyState } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { rubriquePour } from './navigation'

/** Rubrique prévue dans une phase ultérieure. */
export function ComingSoonPage() {
  const utilisateur = useUtilisateur()
  const { pathname } = useLocation()
  const rubrique = rubriquePour(utilisateur, pathname)

  return (
    <Card>
      <EmptyState
        icon={rubrique ? <rubrique.icone aria-hidden className="size-7" /> : <Construction aria-hidden className="size-7" />}
        title={rubrique ? `${rubrique.libelle} · bientôt disponible` : 'Bientôt disponible'}
        description={
          rubrique?.phase
            ? `Cette rubrique arrive avec la phase ${rubrique.phase} d'EPOTracer.`
            : "Cette rubrique arrive dans une prochaine version d'EPOTracer."
        }
      />
    </Card>
  )
}
