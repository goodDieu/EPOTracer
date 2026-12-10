import { isRouteErrorResponse, useRouteError } from 'react-router'
import { PageErreur } from './PageErreur'

/** Erreur imprévue pendant l'affichage (ou chargement d'un écran impossible) : page « incident » illustrée. */
export function ErreurApplication() {
  const erreur = useRouteError()
  if (isRouteErrorResponse(erreur) && erreur.status === 404) return <PageErreur type="introuvable" pleinEcran />
  if (typeof navigator !== 'undefined' && !navigator.onLine) return <PageErreur type="hors-ligne" pleinEcran />
  return <PageErreur type="serveur" pleinEcran />
}
