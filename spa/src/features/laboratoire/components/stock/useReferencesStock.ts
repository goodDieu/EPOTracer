import { useQuery } from '@tanstack/react-query'
import { stockApi } from '../../api'

/** Modèles du catalogue et emplacements du laboratoire, pour les formulaires du stock. */
export function useReferencesStock() {
  const modeles = useQuery({ queryKey: ['stock', 'catalogue', 'tous'], queryFn: () => stockApi.catalogue({ par_page: 100 }) })
  const emplacements = useQuery({ queryKey: ['stock', 'emplacements'], queryFn: () => stockApi.emplacements() })
  return {
    modeles: modeles.data?.data ?? [],
    emplacements: (emplacements.data ?? []).map((e) => ({ value: e.id, label: `${e.nom} · ${e.laboratoire.nom}` })),
  }
}
