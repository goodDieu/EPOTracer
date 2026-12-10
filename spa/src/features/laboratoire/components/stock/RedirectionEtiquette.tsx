import { Navigate, useParams } from 'react-router'

/** /etiquette/:identifiant (adresse du QR code) → inventaire avec la fiche du composant ouverte. */
export function RedirectionEtiquette() {
  const { identifiant = '' } = useParams()

  return <Navigate replace to={`/inventaire?${new URLSearchParams({ etiquette: identifiant }).toString()}`} />
}
