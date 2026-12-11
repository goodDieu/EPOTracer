import { useQuery } from '@tanstack/react-query'
import { referencesApi } from './api'

/** Listes de référence pour les menus déroulants (mises en cache 5 minutes). */
export function useDepartementsOptions() {
  return useQuery({ queryKey: ['references', 'departements'], queryFn: () => referencesApi.departements(), staleTime: 5 * 60_000 })
}

export function useInstitutsOptions() {
  return useQuery({ queryKey: ['references', 'instituts'], queryFn: () => referencesApi.instituts(), staleTime: 5 * 60_000 })
}

/** Filières d'un département ; avec `toutes`, sans département : toutes, libellées « Département · Filière ». */
export function useFilieresOptions(departementId: string | undefined, toutes = false) {
  return useQuery({
    queryKey: ['references', 'filieres', departementId ?? (toutes ? 'toutes' : undefined)],
    queryFn: () => referencesApi.filieres(departementId),
    enabled: Boolean(departementId) || toutes,
    staleTime: 5 * 60_000,
  })
}

/**
 * Classes d'une filière (libellé : nom de la classe) ou, à défaut, d'un département (libellé : « Filière · Classe »,
 * car un même nom de classe peut exister dans plusieurs filières).
 */
export function useClassesOptions(departementId: string | undefined, filiereId?: string) {
  return useQuery({
    queryKey: ['references', 'classes', departementId, filiereId],
    queryFn: () => referencesApi.classes(filiereId ? { filiere_id: filiereId } : { departement_id: departementId }),
    enabled: Boolean(filiereId ?? departementId),
    staleTime: 5 * 60_000,
  })
}

export function useLaboratoiresOptions() {
  return useQuery({ queryKey: ['references', 'laboratoires'], queryFn: () => referencesApi.laboratoires(), staleTime: 5 * 60_000 })
}

export const enOptions = (liste: { id: string; libelle: string }[] | undefined) => (liste ?? []).map((o) => ({ value: o.id, label: o.libelle }))
