import { useId } from 'react'
import { ArrowDown, ArrowUp, CircleAlert, Plus, Trash2 } from 'lucide-react'
import { Button, IconButton } from '@/components/ui'
import { cn } from '@/lib/cn'

interface ListeDynamiqueProps {
  label: string
  aide: string
  placeholder: string
  elements: string[]
  onChange: (elements: string[]) => void
  minimum?: number
  error?: string | undefined
  /** Numérotation [1], [2]… (bibliographies). */
  numerotation?: 'puces' | 'crochets'
  multiligne?: boolean
}

/**
 * Rubrique à éléments multiples : un champ par élément, ajout, suppression et réordonnancement.
 * Au moins deux éléments sont exigés, avec un message clair tant que ce n'est pas le cas.
 */
export function ListeDynamique({ label, aide, placeholder, elements, onChange, minimum = 2, error, numerotation = 'puces', multiligne = false }: ListeDynamiqueProps) {
  const id = useId()
  const remplis = elements.filter((e) => e.trim() !== '').length
  const manque = Math.max(0, minimum - remplis)
  const modifier = (index: number, valeur: string) => {
    onChange(elements.map((e, i) => (i === index ? valeur : e)))
  }
  const deplacer = (index: number, sens: -1 | 1) => {
    const copie = [...elements]
    const cible = index + sens
    const [element] = copie.splice(index, 1)
    if (element === undefined) return
    copie.splice(cible, 0, element)
    onChange(copie)
  }

  return (
    <fieldset className="flex min-w-0 flex-col gap-2" aria-describedby={`${id}-aide`}>
      <legend className="mb-1 text-[0.86rem] font-bold text-info">{label}</legend>
      <p id={`${id}-aide`} className="text-xs text-fg-subtle">
        {aide}
      </p>
      <ol className="flex flex-col gap-2">
        {elements.map((valeur, index) => (
          <li key={index} className="flex items-start gap-2">
            <span aria-hidden className="mt-2.5 w-7 shrink-0 text-right text-xs font-bold text-fg-subtle">
              {numerotation === 'crochets' ? `[${index + 1}]` : `${index + 1}.`}
            </span>
            {multiligne ? (
              <textarea
                rows={2}
                aria-label={`${label}, élément ${index + 1}`}
                placeholder={placeholder}
                value={valeur}
                onChange={(e) => {
                  modifier(index, e.target.value)
                }}
                className="min-w-0 flex-1 rounded-[10px] border border-border bg-surface px-3 py-2 text-[0.9rem] text-fg placeholder:text-fg-subtle focus:border-forest focus:ring-3 focus:ring-forest/15 focus:outline-none"
              />
            ) : (
              <input
                aria-label={`${label}, élément ${index + 1}`}
                placeholder={placeholder}
                value={valeur}
                onChange={(e) => {
                  modifier(index, e.target.value)
                }}
                className="h-10 min-w-0 flex-1 rounded-[10px] border border-border bg-surface px-3 text-[0.9rem] text-fg placeholder:text-fg-subtle focus:border-forest focus:ring-3 focus:ring-forest/15 focus:outline-none"
              />
            )}
            <div className="flex shrink-0">
              <IconButton
                label={`Monter l'élément ${index + 1}`}
                disabled={index === 0}
                onClick={() => {
                  deplacer(index, -1)
                }}
              >
                <ArrowUp aria-hidden className="size-4" />
              </IconButton>
              <IconButton
                label={`Descendre l'élément ${index + 1}`}
                disabled={index === elements.length - 1}
                onClick={() => {
                  deplacer(index, 1)
                }}
              >
                <ArrowDown aria-hidden className="size-4" />
              </IconButton>
              <IconButton
                label={`Supprimer l'élément ${index + 1}`}
                onClick={() => {
                  onChange(elements.filter((_, i) => i !== index))
                }}
              >
                <Trash2 aria-hidden className="size-4 text-danger" />
              </IconButton>
            </div>
          </li>
        ))}
      </ol>
      <div className="flex flex-wrap items-center gap-3 pl-9">
        <Button
          size="sm"
          variant="secondary"
          icon={<Plus aria-hidden className="size-4" />}
          onClick={() => {
            onChange([...elements, ''])
          }}
        >
          Ajouter
        </Button>
        <span role={error ? 'alert' : 'status'} className={cn('flex items-center gap-1 text-xs font-semibold', error || manque ? 'text-warning' : 'text-success')}>
          {error || manque ? <CircleAlert aria-hidden className="size-3.5" /> : null}
          {error ?? (manque ? `Encore ${manque} élément${manque > 1 ? 's' : ''} au minimum.` : `${remplis} élément${remplis > 1 ? 's' : ''}.`)}
        </span>
      </div>
    </fieldset>
  )
}
