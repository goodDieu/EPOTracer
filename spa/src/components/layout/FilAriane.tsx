import { useCallback, useContext, useMemo, useState, type ReactNode } from 'react'
import { ChevronLeft, ChevronRight, House } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation } from 'react-router'
import type { Utilisateur } from '@/features/auth/types'
import { construireFil } from './filAriane'
import { ContexteFilAriane as Contexte } from './useNomFilAriane'

/** Garde les noms réels des pages à paramètre (titre d'un sujet, d'un projet…) pour le fil d'Ariane. */
export function FilArianeProvider({ children }: { children: ReactNode }) {
  const [noms, setNoms] = useState<Record<string, string>>({})
  const nommer = useCallback((chemin: string, nom: string | undefined) => {
    setNoms((actuels) => {
      if (!nom || actuels[chemin] === nom) return actuels
      return { ...actuels, [chemin]: nom }
    })
  }, [])
  const valeur = useMemo(() => ({ noms, nommer }), [noms, nommer])
  return <Contexte.Provider value={valeur}>{children}</Contexte.Provider>
}

/**
 * Fil d'Ariane accessible : « Accueil » puis les pages parentes jusqu'à la page courante.
 * Sur mobile, il se réduit à un lien de retour vers la page parente.
 */
export function FilAriane({ utilisateur }: { utilisateur: Utilisateur }) {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const noms = useContext(Contexte)?.noms ?? {}
  const fil = construireFil(pathname, utilisateur, noms)
  if (fil.length < 2) return null
  const parent = fil[fil.length - 2]

  return (
    <nav aria-label={t('filAriane.etiquette')} className="mb-4 min-w-0 text-[0.8rem] font-semibold text-fg-muted">
      {parent?.to ? (
        <Link to={parent.to} className="inline-flex max-w-full items-center gap-1 rounded-md py-1 text-forest hover:underline sm:hidden">
          <ChevronLeft aria-hidden className="size-4 shrink-0" />
          <span className="truncate">{parent.to === '/' ? t('filAriane.accueil') : parent.libelle}</span>
        </Link>
      ) : null}
      <ol className="hidden min-w-0 flex-wrap items-center gap-1 sm:flex">
        {fil.map((m, i) => (
          <li key={`${m.to ?? 'ici'}-${String(i)}`} className="flex min-w-0 items-center gap-1">
            {i > 0 ? <ChevronRight aria-hidden className="size-3.5 shrink-0 text-fg-subtle" /> : null}
            {m.to ? (
              <Link to={m.to} title={m.libelle} className="inline-flex max-w-[16rem] items-center gap-1 truncate rounded-md hover:text-forest hover:underline">
                {i === 0 ? <House aria-hidden className="size-3.5 shrink-0" /> : null}
                <span className="truncate">{i === 0 ? t('filAriane.accueil') : m.libelle}</span>
              </Link>
            ) : (
              <span aria-current="page" title={m.libelle} className="max-w-[22rem] truncate text-fg">
                {m.libelle}
              </span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  )
}
