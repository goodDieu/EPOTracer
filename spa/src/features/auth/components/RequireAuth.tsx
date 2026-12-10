import { Navigate, Outlet, useLocation } from 'react-router'
import { ChargementPage } from '@/components/ui'
import { SESSION_EXPIREE } from '@/lib/api'
import { useMe } from '../hooks'

function EcranChargement() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-paper">
      <ChargementPage />
    </div>
  )
}

/** Protège les routes : session requise, et changement de mot de passe imposé si nécessaire. */
export function RequireAuth() {
  const { data: utilisateur, isPending } = useMe()
  const location = useLocation()

  if (isPending) return <EcranChargement />
  if (!utilisateur) {
    // Session perdue en cours d'utilisation : page explicative plutôt qu'un renvoi muet vers la connexion.
    let expiree = false
    try {
      expiree = sessionStorage.getItem(SESSION_EXPIREE) === '1'
      sessionStorage.removeItem(SESSION_EXPIREE)
    } catch {
      // Stockage indisponible : renvoi direct vers la connexion.
    }
    return <Navigate to={expiree ? '/session-expiree' : '/connexion'} replace state={{ depuis: location.pathname }} />
  }
  if (utilisateur.doit_changer_mot_de_passe && location.pathname !== '/changer-mot-de-passe') {
    return <Navigate to="/changer-mot-de-passe" replace />
  }

  return <Outlet />
}

/** Écrans publics (connexion…) : un utilisateur déjà connecté est renvoyé au tableau de bord. */
export function RedirectIfAuthenticated() {
  const { data: utilisateur, isPending } = useMe()

  if (isPending) return <EcranChargement />
  if (utilisateur) return <Navigate to="/" replace />

  return <Outlet />
}
