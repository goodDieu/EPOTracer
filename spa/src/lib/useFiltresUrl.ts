import { useCallback } from 'react'
import { useSearchParams } from 'react-router'

/**
 * Filtres de liste conservés dans l'adresse (partageables, retour arrière possible).
 * Changer un filtre ramène à la première page.
 */
export function useFiltresUrl<K extends string>(cles: readonly K[]) {
  const [params, setParams] = useSearchParams()

  const filtres = Object.fromEntries(cles.map((c) => [c, params.get(c) ?? ''])) as Record<K, string>
  const page = Number(params.get('page') ?? '1') || 1

  const changer = useCallback(
    (cle: K | 'page', valeur: string | number) => {
      setParams(
        (actuels) => {
          const suivants = new URLSearchParams(actuels)
          if (valeur === '' || valeur === 1) suivants.delete(cle)
          else suivants.set(cle, String(valeur))
          if (cle !== 'page') suivants.delete('page')
          return suivants
        },
        { replace: true },
      )
    },
    [setParams],
  )

  return { filtres, page, changer }
}
