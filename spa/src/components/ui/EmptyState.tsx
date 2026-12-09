import type { ReactNode } from 'react'

interface EmptyStateProps {
  icon: ReactNode
  title: string
  description?: string
  action?: ReactNode
}

export function EmptyState({ icon, title, description, action }: EmptyStateProps) {
  return (
    <div className="grid min-h-[220px] content-center justify-items-center gap-2 px-6 py-10 text-center">
      <div className="mb-1 grid size-12 place-items-center rounded-xl bg-forest-soft text-forest">{icon}</div>
      <h2 className="text-[1.02rem] font-bold text-fg">{title}</h2>
      {description ? <p className="max-w-sm text-[0.82rem] leading-relaxed text-fg-subtle">{description}</p> : null}
      {action}
    </div>
  )
}
