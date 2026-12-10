/**
 * Identifiant d'un composant à partir de ce qu'a lu la caméra ou la douchette :
 * - l'adresse encodée dans le QR code (https://…/etiquette/EPO-26-7FK2QA) ;
 * - ou l'identifiant brut (Code 128, saisie à la main).
 */
export function identifiantDepuisLecture(texte: string): string {
  const brut = texte.trim()
  if (brut === '') return ''
  try {
    const adresse = new URL(brut)
    const morceaux = adresse.pathname.split('/').filter(Boolean)
    const position = morceaux.indexOf('etiquette')
    const suivant = position === -1 ? undefined : morceaux[position + 1]
    if (suivant) return decodeURIComponent(suivant).trim()
    const parametre = adresse.searchParams.get('etiquette')
    if (parametre) return parametre.trim()
  } catch {
    // Pas une adresse : identifiant brut.
  }

  return brut
}
