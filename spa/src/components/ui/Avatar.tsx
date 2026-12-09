import { cn } from '@/lib/cn'

const TEINTES = [
  'bg-forest-soft text-forest',
  'bg-blue-soft text-info',
  'bg-amber-soft text-warning',
  'bg-violet-soft text-violet',
  'bg-success-soft text-success',
]

/** Initiales sur fond teinté, couleur stable pour une même personne. */
export function Avatar({ prenom, nom, taille = 'md', className }: { prenom: string; nom: string; taille?: 'sm' | 'md' | 'lg'; className?: string }) {
  const texte = `${prenom}${nom}`
  let cle = 0
  for (let i = 0; i < texte.length; i++) cle += texte.charCodeAt(i)
  return (
    <span
      aria-hidden
      className={cn(
        'grid shrink-0 place-items-center rounded-full font-extrabold',
        TEINTES[cle % TEINTES.length],
        { sm: 'size-7 text-[0.7rem]', md: 'size-9 text-xs', lg: 'size-12 text-sm' }[taille],
        className,
      )}
    >
      {`${prenom.charAt(0)}${nom.charAt(0)}`.toUpperCase()}
    </span>
  )
}
