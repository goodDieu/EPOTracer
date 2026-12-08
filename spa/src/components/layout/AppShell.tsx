import { useState } from 'react'
import { LogOut, Menu, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { NavLink, Outlet, useNavigate } from 'react-router'
import { useLogout, useUtilisateur } from '@/features/auth/hooks'
import { cn } from '@/lib/cn'
import { navigationParProfil } from './navigation'
import { ThemeToggle } from './ThemeToggle'

function initiales(prenom: string, nom: string): string {
  return `${prenom.charAt(0)}${nom.charAt(0)}`.toUpperCase()
}

/** Ossature de l'application : menu latéral selon le profil, barre supérieure. */
export function AppShell() {
  const { t } = useTranslation()
  const utilisateur = useUtilisateur()
  const logout = useLogout()
  const navigate = useNavigate()
  const [menuOuvert, setMenuOuvert] = useState(false)
  const liens = navigationParProfil[utilisateur.type_profil.code]

  const seDeconnecter = () => {
    logout.mutate(undefined, {
      onSettled: () => {
        void navigate('/connexion', { replace: true })
      },
    })
  }

  return (
    <div className="flex min-h-screen">
      {menuOuvert ? (
        <button
          type="button"
          aria-label={t('navigation.fermerMenu')}
          className="fixed inset-0 z-30 bg-slate-950/40 lg:hidden"
          onClick={() => {
            setMenuOuvert(false)
          }}
        />
      ) : null}

      <aside
        className={cn(
          'fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-border bg-surface transition-transform lg:static lg:translate-x-0',
          menuOuvert ? 'translate-x-0' : '-translate-x-full',
        )}
      >
        <div className="flex h-16 items-center gap-3 border-b border-border px-5">
          <img src="/logo_epo.jpeg" alt="" className="size-9 rounded-lg object-cover" />
          <span className="text-base font-semibold text-fg">EPOTracer</span>
          <button
            type="button"
            aria-label={t('navigation.fermerMenu')}
            className="ml-auto rounded-md p-1 text-fg-muted hover:text-fg lg:hidden"
            onClick={() => {
              setMenuOuvert(false)
            }}
          >
            <X aria-hidden className="size-5" />
          </button>
        </div>
        <nav aria-label={t('navigation.principale')} className="flex-1 overflow-y-auto p-3">
          <ul className="flex flex-col gap-1">
            {liens.map(({ to, cle, icone: Icone }) => (
              <li key={to}>
                <NavLink
                  to={to}
                  end={to === '/'}
                  onClick={() => {
                    setMenuOuvert(false)
                  }}
                  className={({ isActive }) =>
                    cn(
                      'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                      isActive
                        ? 'bg-primary-50 text-primary-800 dark:bg-primary-800/30 dark:text-primary-100'
                        : 'text-fg-muted hover:bg-surface-muted hover:text-fg',
                    )
                  }
                >
                  <Icone aria-hidden className="size-5 shrink-0" />
                  {t(cle as 'navigation.tableauDeBord')}
                </NavLink>
              </li>
            ))}
          </ul>
        </nav>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-border bg-surface/90 px-4 backdrop-blur sm:px-6">
          <button
            type="button"
            aria-label={t('navigation.ouvrirMenu')}
            aria-expanded={menuOuvert}
            className="rounded-md p-1.5 text-fg-muted hover:text-fg lg:hidden"
            onClick={() => {
              setMenuOuvert(true)
            }}
          >
            <Menu aria-hidden className="size-5" />
          </button>

          <div className="ml-auto flex items-center gap-2 sm:gap-3">
            <ThemeToggle />
            <div className="flex items-center gap-3 rounded-lg px-2 py-1">
              <span
                aria-hidden
                className="flex size-9 items-center justify-center rounded-full bg-primary-100 text-sm font-semibold text-primary-800 dark:bg-primary-800/40 dark:text-primary-100"
              >
                {initiales(utilisateur.prenom, utilisateur.nom)}
              </span>
              <div className="hidden flex-col leading-tight sm:flex">
                <span className="text-sm font-semibold text-fg">{utilisateur.nom_complet}</span>
                <span className="text-xs text-fg-muted">{utilisateur.type_profil.libelle}</span>
              </div>
            </div>
            <button
              type="button"
              onClick={seDeconnecter}
              disabled={logout.isPending}
              aria-label={t('navigation.deconnexion')}
              title={t('navigation.deconnexion')}
              className="flex size-9 items-center justify-center rounded-lg text-fg-muted hover:bg-surface-muted hover:text-red-600"
            >
              <LogOut aria-hidden className="size-5" />
            </button>
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 lg:p-8">
          <Outlet />
        </main>
      </div>
    </div>
  )
}
