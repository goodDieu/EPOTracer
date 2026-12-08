import type { ReactNode } from 'react'
import { ThemeToggle } from './ThemeToggle'

interface AuthLayoutProps {
  title: string
  subtitle?: string
  icon?: ReactNode
  children: ReactNode
}

/** Mise en page centrée des écrans d'authentification. */
export function AuthLayout({ title, subtitle, icon, children }: AuthLayoutProps) {
  return (
    <div className="relative flex min-h-screen items-center justify-center px-4 py-10">
      <div className="absolute top-4 right-4">
        <ThemeToggle />
      </div>
      <main className="w-full max-w-md">
        <div className="mb-6 flex flex-col items-center gap-3 text-center">
          <img src="/logo_epo.jpeg" alt="Logo de l'EPO" className="size-16 rounded-2xl object-cover shadow-sm" />
          <p className="text-sm font-semibold tracking-wide text-primary-700 dark:text-primary-200">EPOTracer</p>
        </div>
        <div className="rounded-2xl border border-border bg-surface p-6 shadow-sm sm:p-8">
          <div className="mb-6 flex flex-col gap-2">
            <h1 className="flex items-center gap-2 text-xl font-semibold text-fg">
              {icon}
              {title}
            </h1>
            {subtitle ? <p className="text-sm text-fg-muted">{subtitle}</p> : null}
          </div>
          {children}
        </div>
      </main>
    </div>
  )
}
