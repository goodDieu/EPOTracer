/** Réponse paginée Laravel (API Resources). */
export interface Page<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export interface Option {
  id: string
  libelle: string
}

export interface Reference {
  id: string
  nom: string
}

export interface CodeLibelle<C extends string = string> {
  code: C
  libelle: string
}
