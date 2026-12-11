import { createContext, useContext, useEffect } from 'react'
import { useLocation } from 'react-router'

export interface ContexteNoms {
  noms: Record<string, string>
  nommer: (chemin: string, nom: string | undefined) => void
}

export const ContexteFilAriane = createContext<ContexteNoms | null>(null)

/** Donne au fil d'Ariane le nom réel de la page courante (ou d'un autre chemin, ex. la page parente). */
export function useNomFilAriane(nom: string | undefined, chemin?: string) {
  const contexte = useContext(ContexteFilAriane)
  const { pathname } = useLocation()
  const cible = chemin ?? pathname
  useEffect(() => {
    contexte?.nommer(cible, nom)
  }, [contexte, cible, nom])
}
