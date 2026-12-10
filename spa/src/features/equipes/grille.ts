/** Grille qui s'adapte au nombre d'équipes : une carte large, deux colonnes, puis trois. */
export function grilleEquipes(nombre: number): string {
  if (nombre <= 1) return 'grid grid-cols-1'
  if (nombre === 2) return 'grid grid-cols-1 gap-5 lg:grid-cols-2'
  return 'grid grid-cols-1 gap-5 md:grid-cols-2 2xl:grid-cols-3'
}
