import { useSyncExternalStore } from 'react'

/** Vrai quand la requête média correspond (ex. « (min-width: 1024px) »). */
export function useMediaQuery(requete: string): boolean {
  return useSyncExternalStore(
    (rappel) => {
      const media = window.matchMedia(requete)
      media.addEventListener('change', rappel)
      return () => {
        media.removeEventListener('change', rappel)
      }
    },
    () => window.matchMedia(requete).matches,
    () => false,
  )
}
