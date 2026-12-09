import { useQuery } from '@tanstack/react-query'
import { referencesApi } from './api'

/** Listes de référence pour les menus déroulants (mises en cache 5 minutes). */
export function useDepartementsOptions() {
  return useQuery({ queryKey: ['references', 'departements'], queryFn: () => referencesApi.departements(), staleTime: 5 * 60_000 })
}

export function useInstitutsOptions() {
  return useQuery({ queryKey: ['references', 'instituts'], queryFn: () => referencesApi.instituts(), staleTime: 5 * 60_000 })
}

export function useFilieresOptions(departementId: string | undefined) {
  return useQuery({
    queryKey: ['references', 'filieres', departementId],
    queryFn: () => referencesApi.filieres(departementId),
    enabled: Boolean(departementId),
    staleTime: 5 * 60_000,
  })
}

export function useClassesOptions(departementId: string | undefined) {
  return useQuery({
    queryKey: ['references', 'classes', departementId],
    queryFn: () => referencesApi.classes(departementId),
    enabled: Boolean(departementId),
    staleTime: 5 * 60_000,
  })
}

export function useLaboratoiresOptions() {
  return useQuery({ queryKey: ['references', 'laboratoires'], queryFn: () => referencesApi.laboratoires(), staleTime: 5 * 60_000 })
}

export const enOptions = (liste: { id: string; libelle: string }[] | undefined) => (liste ?? []).map((o) => ({ value: o.id, label: o.libelle }))
