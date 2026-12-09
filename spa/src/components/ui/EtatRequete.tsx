import { CircleAlert, LoaderCircle, RotateCw, WifiOff } from 'lucide-react'
import { ApiError } from '@/lib/api'
import { Button } from './Button'

/** Chargement d'une page : indicateur centré dans la zone de contenu. */
export function ChargementPage({ label = 'Chargement…', compact = false }: { label?: string; compact?: boolean }) {
  return (
    <div role="status" aria-live="polite" className={`flex ${compact ? 'min-h-32' : 'min-h-[45vh]'} w-full flex-col items-center justify-center gap-3 text-fg-muted`}>
      <LoaderCircle aria-hidden className="size-8 animate-spin text-forest" />
      <span className="text-sm font-semibold">{label}</span>
    </div>
  )
}

/** Échec d'une requête : message clair et bouton « Réessayer » au lieu d'un chargement sans fin. */
export function ErreurRequete({ erreur, onRessayer, compact = false }: { erreur: unknown; onRessayer: () => void; compact?: boolean }) {
  const horsLigne = typeof navigator !== 'undefined' && !navigator.onLine
  const statut = erreur instanceof ApiError ? erreur.status : 0
  const titre =
    horsLigne || statut === 0 ? 'Connexion impossible' : statut === 403 ? 'Accès refusé' : statut === 404 ? 'Élément introuvable' : statut === 503 ? 'Maintenance en cours' : 'Le chargement a échoué'
  const message =
    horsLigne || statut === 0
      ? 'Le serveur ne répond pas : vérifiez votre connexion puis réessayez.'
      : statut === 403 || statut === 404
        ? erreur instanceof ApiError
          ? erreur.message
          : ''
        : 'Une erreur est survenue côté serveur. Réessayez ; si elle persiste, prévenez l’administration.'
  return (
    <div role="alert" className={`flex ${compact ? 'min-h-32' : 'min-h-[40vh]'} w-full flex-col items-center justify-center gap-3 rounded-xl border border-border bg-surface p-8 text-center`}>
      {horsLigne || statut === 0 ? <WifiOff aria-hidden className="size-8 text-warning" /> : <CircleAlert aria-hidden className="size-8 text-danger" />}
      <p className="text-base font-extrabold text-fg">{titre}</p>
      <p className="max-w-md text-sm text-fg-muted">{message}</p>
      {statut !== 403 && statut !== 404 ? (
        <Button variant="secondary" icon={<RotateCw aria-hidden className="size-4" />} onClick={onRessayer}>
          Réessayer
        </Button>
      ) : null}
    </div>
  )
}
