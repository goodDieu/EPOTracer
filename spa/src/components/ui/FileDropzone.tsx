import { useId, useRef, useState, type DragEvent } from 'react'
import { FileUp } from 'lucide-react'
import { cn } from '@/lib/cn'

interface FileDropzoneProps {
  accept: string
  label: string
  hint: string
  fichier: File | null
  onFichier: (fichier: File | null) => void
  disabled?: boolean
}

/** Zone de dépôt (glisser-déposer ou clic), utilisable au clavier. */
export function FileDropzone({ accept, label, hint, fichier, onFichier, disabled }: FileDropzoneProps) {
  const id = useId()
  const champ = useRef<HTMLInputElement>(null)
  const [survol, setSurvol] = useState(false)

  const deposer = (e: DragEvent<HTMLLabelElement>) => {
    e.preventDefault()
    setSurvol(false)
    if (disabled) return
    const depose = e.dataTransfer.files[0]
    if (depose) onFichier(depose)
  }

  return (
    <label
      htmlFor={id}
      onDragOver={(e) => {
        e.preventDefault()
        setSurvol(true)
      }}
      onDragLeave={() => {
        setSurvol(false)
      }}
      onDrop={deposer}
      className={cn(
        'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-6 py-8 text-center transition-colors focus-within:outline-2 focus-within:outline-[var(--focus)]',
        survol ? 'border-forest bg-forest-soft' : 'border-border-strong bg-surface-muted hover:border-forest',
        disabled && 'cursor-not-allowed opacity-60',
      )}
    >
      <span className="flex size-12 items-center justify-center rounded-full bg-forest-soft text-forest">
        <FileUp aria-hidden className="size-6" />
      </span>
      <span className="text-sm font-medium text-fg">{fichier ? fichier.name : label}</span>
      <span className="text-xs text-fg-muted">{fichier ? `${(fichier.size / 1024).toFixed(0)} Ko · cliquez pour changer` : hint}</span>
      <input
        ref={champ}
        id={id}
        type="file"
        accept={accept}
        disabled={disabled}
        className="sr-only"
        onChange={(e) => {
          onFichier(e.target.files?.[0] ?? null)
        }}
      />
    </label>
  )
}
