/** Identifiant de l'élément décrivant le champ (erreur prioritaire sur l'aide). */
export function describedBy(id: string, error?: string, hint?: string): string | undefined {
  if (error) return `${id}-erreur`
  if (hint) return `${id}-aide`
  return undefined
}
