import { useEffect, useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { BookOpenCheck, Lightbulb, LoaderCircle } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Card, CardBody, CardHeader } from '@/components/ui'
import { sujetsApi } from '../api'
import type { Similaires } from '../types'

interface Texte {
  titre: string
  description?: string
  mots_cles?: string[]
  exclure?: string
}

/** Valeur stabilisée après une pause de frappe (évite une requête par touche). */
function useApresPause<T>(valeur: T, delai = 500): T {
  const [stable, setStable] = useState(valeur)
  useEffect(() => {
    const minuteur = window.setTimeout(() => {
      setStable(valeur)
    }, delai)
    return () => {
      window.clearTimeout(minuteur)
    }
  }, [valeur, delai])
  return stable
}

function Resultats({ donnees }: { donnees: Similaires }) {
  if (donnees.sujets.length === 0 && donnees.projets.length === 0) {
    return <p className="text-[0.84rem] text-fg-muted">Aucun sujet ni projet proche : ce sujet semble nouveau.</p>
  }

  return (
    <div className="flex flex-col gap-4">
      {donnees.projets.length ? (
        <div>
          <p className="mb-2 flex items-center gap-1.5 text-xs font-bold tracking-wide text-fg-muted uppercase">
            <BookOpenCheck aria-hidden className="size-3.5" /> Projets déjà réalisés
          </p>
          <ul className="flex flex-col gap-2">
            {donnees.projets.map((p) => (
              <li key={p.id} className="rounded-lg border border-border p-2.5">
                <Link to={p.nature === 'ARCHIVE' ? `/projets-anterieurs/archives/${p.id}` : `/projets/${p.id}`} className="text-[0.86rem] font-semibold text-forest hover:underline">
                  {p.titre}
                </Link>
                <p className="text-xs text-fg-muted">{[p.annee ? `Année ${p.annee}` : null, p.departement, ...p.raisons].filter(Boolean).join(' · ')}</p>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
      {donnees.sujets.length ? (
        <div>
          <p className="mb-2 text-xs font-bold tracking-wide text-fg-muted uppercase">Sujets proches</p>
          <ul className="flex flex-col gap-2">
            {donnees.sujets.map((s) => (
              <li key={s.id} className="rounded-lg border border-border p-2.5">
                <div className="flex flex-wrap items-center gap-2">
                  <Link to={`/sujets/${s.id}`} className="text-[0.86rem] font-semibold text-forest hover:underline">
                    {s.titre}
                  </Link>
                  <Badge>{s.statut.libelle}</Badge>
                </div>
                <p className="text-xs text-fg-muted">{s.raisons.join(' · ')}</p>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </div>
  )
}

/** Pendant la rédaction : sujets et projets publiés proches du titre, de la description et des mots clés saisis. */
export function SuggestionsSimilaires({ texte }: { texte: Texte }) {
  const stable = useApresPause(texte)
  const actif = stable.titre.trim().length >= 4 || (stable.mots_cles ?? []).some((m) => m.trim())
  const requete = useQuery({
    queryKey: ['sujets', 'similaires', stable],
    queryFn: () => sujetsApi.similaires(stable),
    enabled: actif,
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  })

  return (
    <Card>
      <CardHeader
        title="Projets similaires"
        icon={requete.isFetching ? <LoaderCircle aria-hidden className="size-4 animate-spin text-forest" /> : <Lightbulb aria-hidden className="size-4 text-accent" />}
      />
      <CardBody aria-live="polite">
        {!actif ? (
          <p className="text-[0.84rem] text-fg-muted">Saisissez le titre ou les mots clés : EPOTracer vous signale les sujets et projets déjà traités.</p>
        ) : requete.data ? (
          <Resultats donnees={requete.data} />
        ) : requete.isError ? (
          <p className="text-[0.84rem] text-fg-muted">La recherche de projets similaires est indisponible pour le moment.</p>
        ) : (
          <p className="text-[0.84rem] text-fg-muted">Recherche en cours…</p>
        )}
      </CardBody>
    </Card>
  )
}

/** Sur la fiche d'un sujet : projets et sujets proches. */
export function ProjetsSimilairesDuSujet({ sujetId }: { sujetId: string }) {
  const requete = useQuery({ queryKey: ['sujets', sujetId, 'similaires'], queryFn: () => sujetsApi.similairesDuSujet(sujetId) })
  if (!requete.data) return null

  return (
    <Card>
      <CardHeader title="Projets similaires" icon={<Lightbulb aria-hidden className="size-4 text-accent" />} />
      <CardBody>
        <Resultats donnees={requete.data} />
      </CardBody>
    </Card>
  )
}
