const options = (o: Record<string, string>) => Object.entries(o).map(([value, label]) => ({ value, label }))

export const NATURES_ECHEANCE = options({
  SOUMISSION_IDEE: 'Soumission des idées',
  CHOIX_SUJET: 'Choix du sujet',
  RESERVATION_STOCK: 'Réservation du stock',
  LISTE_ACHAT: "Dépôt de la liste d'achat",
  RETRAIT_MATERIEL: 'Retrait du matériel',
  DEPOT_RAPPORT: 'Dépôt du rapport',
  SOUTENANCE: 'Soutenances',
  RESTITUTION: 'Restitution du matériel',
})

export const TYPES_DOCUMENT = options({
  RAPPORT: 'Rapport',
  PRESENTATION: 'Présentation',
  CAHIER_DES_CHARGES: 'Cahier des charges',
  SCHEMA: 'Schéma',
  CODE_SOURCE: 'Code source',
  AUTRE: 'Autre document',
})

/** Type réservé aux documents déposés par l'entreprise (non proposé à l'équipe). */
export const LIBELLE_RESSOURCE_ENTREPRISE = "Document de l'entreprise"

export const ETATS_PROTOTYPE = options({
  FONCTIONNEL: 'Fonctionnel',
  PARTIEL: 'Partiellement fonctionnel',
  NON_FONCTIONNEL: 'Non fonctionnel',
})

export const SATISFACTIONS = options({
  SATISFAISANT: 'Satisfaisant',
  PARTIELLEMENT_SATISFAISANT: 'Partiellement satisfaisant',
  INSATISFAISANT: 'Insatisfaisant',
})

export const FORMES_RENCONTRE = options({
  PRESENTIEL: 'En présentiel',
  EN_LIGNE: 'En ligne',
})

export const ROLES_JURY = options({
  PRESIDENT: 'Président',
  EXAMINATEUR: 'Examinateur',
  ENCADRANT: 'Encadrant',
  INVITE: 'Invité',
})

/** Formats acceptés pour les livrables (contrôlés aussi par l'API sur le contenu). */
export const ACCEPT_DOCUMENTS = '.pdf,.zip,.txt,.md,.png,.jpg,.jpeg,.docx,.pptx,.xlsx,.odt,.odp'
export const TAILLE_MAX_MO = 20

export function formatTaille(octets: number): string {
  if (octets < 1024) return `${octets} o`
  if (octets < 1024 * 1024) return `${Math.round(octets / 1024)} Ko`
  return `${(octets / 1024 / 1024).toFixed(1).replace('.', ',')} Mo`
}

/** Valeur d'un champ datetime-local à partir d'une date ISO (heure locale). */
export function versChampDateHeure(iso: string | null | undefined): string {
  if (!iso) return ''
  const d = new Date(iso)
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
}

/** Date ISO avec fuseau à partir d'un champ datetime-local. */
export function depuisChampDateHeure(valeur: string): string {
  return new Date(valeur).toISOString()
}

/** Vrai si la valeur d'un champ date/heure désigne un instant à venir. */
export function dansLeFutur(valeur: string): boolean {
  return valeur !== '' && new Date(valeur).getTime() > Date.now()
}
