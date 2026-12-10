/** Valeur absente dans un tableau, une carte ou une ligne d'information. */
export const NON_RENSEIGNE = '-'

const date = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' })
const dateCourte = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short' })
const dateHeure = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })

export function formatDate(valeur: string | null | undefined): string {
  return valeur ? date.format(new Date(valeur)) : NON_RENSEIGNE
}

export function formatDateCourte(valeur: string | null | undefined): string {
  return valeur ? dateCourte.format(new Date(valeur)) : NON_RENSEIGNE
}

/** « 08/12/2026 à 09 h 14 » */
export function formatDateHeure(valeur: string | null | undefined): string {
  if (!valeur) return NON_RENSEIGNE
  const parties = dateHeure.formatToParts(new Date(valeur))
  const v = (type: string) => parties.find((p) => p.type === type)?.value ?? ''
  return `${v('day')}/${v('month')}/${v('year')} à ${v('hour')} h ${v('minute')}`
}

export function pluriel(n: number, singulier: string, plurielForme = `${singulier}s`): string {
  return `${n} ${n > 1 ? plurielForme : singulier}`
}

const nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 })

/** « 12 500 FCFA » ; NON_RENSEIGNE pour une valeur absente. */
export function formatFcfa(valeur: number | null | undefined): string {
  return valeur === null || valeur === undefined ? NON_RENSEIGNE : `${nombre.format(valeur)} FCFA`
}
