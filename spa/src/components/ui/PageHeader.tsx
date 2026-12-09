import type { ReactNode } from 'react'

interface PageHeaderProps {
  title: string
  description?: string
  icon?: ReactNode
  actions?: ReactNode
  /** Petit libellé au-dessus du titre (rubrique). */
  eyebrow?: string
}

/** En-tête de page (style « module » de la v1). */
export function PageHeader({ title, description, icon, actions, eyebrow }: PageHeaderProps) {
  return (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div className="flex flex-col">
        {eyebrow ? <p className="mb-2.5 text-xs font-extrabold tracking-[0.09em] text-fg-subtle uppercase">{eyebrow}</p> : null}
        <div className="flex items-center gap-2.5">
          {icon ? (
            <span className="grid size-[34px] shrink-0 place-items-center rounded-[10px] border border-border bg-surface text-forest shadow-card">{icon}</span>
          ) : null}
          <h1 className="text-[1.45rem] leading-tight font-extrabold tracking-[-0.04em] text-fg">{title}</h1>
        </div>
        {description ? <p className={`mt-2 max-w-3xl text-[0.86rem] text-fg-muted ${icon ? 'sm:ml-11' : ''}`}>{description}</p> : null}
      </div>
      {actions ? <div className="flex shrink-0 flex-wrap gap-2">{actions}</div> : null}
    </div>
  )
}
