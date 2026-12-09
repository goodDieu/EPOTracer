import { useEffect, useState } from 'react'
import { Search, X } from 'lucide-react'

interface SearchInputProps {
  value: string
  onChange: (valeur: string) => void
  placeholder: string
  label?: string
  delai?: number
}

/** Recherche avec temporisation : la requête part quand l'utilisateur arrête de taper. */
export function SearchInput({ value, onChange, placeholder, label, delai = 300 }: SearchInputProps) {
  const [saisie, setSaisie] = useState(value)
  const [valeurConnue, setValeurConnue] = useState(value)

  // La valeur change de l'extérieur (filtre effacé, retour arrière) : la saisie suit.
  if (value !== valeurConnue) {
    setValeurConnue(value)
    setSaisie(value)
  }

  useEffect(() => {
    if (saisie === value) return
    const minuterie = window.setTimeout(() => {
      onChange(saisie)
    }, delai)
    return () => {
      window.clearTimeout(minuterie)
    }
  }, [saisie, value, onChange, delai])

  return (
    <div className="relative w-full sm:max-w-xs">
      <Search aria-hidden className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-muted" />
      <input
        type="search"
        value={saisie}
        aria-label={label ?? placeholder}
        placeholder={placeholder}
        onChange={(e) => {
          setSaisie(e.target.value)
        }}
        className="h-10 w-full rounded-lg border border-border bg-surface pr-9 pl-9 text-[0.86rem] text-fg placeholder:text-fg-subtle focus:border-forest focus:ring-3 focus:ring-forest/15 focus:outline-none [&::-webkit-search-cancel-button]:hidden"
      />
      {saisie ? (
        <button
          type="button"
          aria-label="Effacer la recherche"
          onClick={() => {
            setSaisie('')
            onChange('')
          }}
          className="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-fg-muted hover:text-fg"
        >
          <X aria-hidden className="size-4" />
        </button>
      ) : null}
    </div>
  )
}
