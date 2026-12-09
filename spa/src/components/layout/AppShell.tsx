import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, LogOut, Menu, UserRound, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router'
import { useLogout, useUtilisateur } from '@/features/auth/hooks'
import { NotificationBell } from '@/features/notifications/NotificationBell'
import { api } from '@/lib/api'
import { cn } from '@/lib/cn'
import { navigationPour, rubriquePour } from './navigation'
import { ThemeToggle } from './ThemeToggle'

const CLE_REPLI = 'epotracer.menu-replie'

function initiales(prenom: string, nom: string): string {
  return `${prenom.charAt(0)}${nom.charAt(0)}`.toUpperCase()
}

function lireRepli(): boolean {
  try {
    return localStorage.getItem(CLE_REPLI) === '1'
  } catch {
    return false
  }
}

/**
 * Ossature de l'application (reprise de la v1) : menu latéral par profil avec la carte de
 * l'établissement, barre supérieure avec fil d'Ariane, notifications et menu du compte.
 */
export function AppShell() {
  const { t } = useTranslation()
  const utilisateur = useUtilisateur()
  const logout = useLogout()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const [menuOuvert, setMenuOuvert] = useState(false)
  const [replie, setReplie] = useState(lireRepli)
  const groupes = navigationPour(utilisateur)
  const rubrique = pathname === '/' ? 'Tableau de bord' : (rubriquePour(utilisateur, pathname)?.libelle ?? TITRES[pathname] ?? (pathname.startsWith('/sujets/') ? 'Fiche de sujet' : pathname.startsWith('/projets/') ? 'Espace projet' : undefined))
  const espace = utilisateur.chef_departement ? 'Chef de département' : utilisateur.type_profil.libelle

  const etablissement = useQuery({
    queryKey: ['etablissement', 'public'],
    queryFn: async () => (await api.get<{ data: { nom: string; sigle: string | null; logo_url: string | null } }>('/etablissement')).data,
    staleTime: 10 * 60_000,
  })

  const basculerRepli = () => {
    const suivant = !replie
    setReplie(suivant)
    try {
      localStorage.setItem(CLE_REPLI, suivant ? '1' : '0')
    } catch {
      // Préférence non mémorisée (navigation privée).
    }
  }

  const seDeconnecter = () => {
    logout.mutate(undefined, {
      onSettled: () => {
        void navigate('/connexion', { replace: true })
      },
    })
  }

  return (
    <div className="flex min-h-screen bg-paper">
      {menuOuvert ? (
        <button
          type="button"
          aria-label={t('navigation.fermerMenu')}
          className="fixed inset-0 z-30 bg-[rgb(16_25_35/45%)] lg:hidden"
          onClick={() => {
            setMenuOuvert(false)
          }}
        />
      ) : null}

      <aside
        className={cn(
          'fixed inset-y-0 left-0 z-40 flex w-[258px] flex-col border-r border-border bg-surface px-3.5 pt-[18px] pb-3 transition-[transform,width] duration-200',
          menuOuvert ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
          replie && 'lg:w-[76px] lg:px-2',
        )}
      >
        <div className="relative flex h-[49px] items-center justify-between px-1">
          <Link to="/" className="flex items-center gap-2.5" aria-label="EPOTracer, tableau de bord">
            <span className="grid size-[34px] shrink-0 place-items-center overflow-hidden rounded-[11px] border border-border bg-white">
              <img src="/logo_epo.jpeg" alt="" className="size-full object-cover" />
            </span>
            <span className={cn('leading-tight', replie && 'lg:hidden')}>
              <strong className="block text-[15px] font-extrabold tracking-[-0.5px] text-fg">EPOTracer</strong>
              <small className="text-xs font-semibold tracking-[0.03em] text-fg-subtle">Atelier des projets</small>
            </span>
          </Link>
          <button
            type="button"
            onClick={basculerRepli}
            aria-label={replie ? 'Déplier le menu' : 'Replier le menu'}
            title={replie ? 'Déplier le menu' : 'Replier le menu'}
            className={cn('hidden size-[25px] place-items-center rounded-lg border border-border text-fg-subtle hover:text-fg lg:grid', replie && 'absolute -right-1')}
          >
            {replie ? <ChevronRight aria-hidden className="size-3.5" /> : <ChevronLeft aria-hidden className="size-3.5" />}
          </button>
          <button
            type="button"
            aria-label={t('navigation.fermerMenu')}
            className="rounded-md p-1 text-fg-muted hover:text-fg lg:hidden"
            onClick={() => {
              setMenuOuvert(false)
            }}
          >
            <X aria-hidden className="size-5" />
          </button>
        </div>

        <div className={cn('mt-5 flex items-center gap-2.5 rounded-[11px] border border-border bg-surface-muted p-2.5', replie && 'lg:hidden')}>
          <span className="grid size-8 shrink-0 place-items-center overflow-hidden rounded-[9px] bg-white">
            <img src={etablissement.data?.logo_url ?? '/logo_epo.jpeg'} alt="" className="size-full object-cover" />
          </span>
          <span className="grid min-w-0 gap-0.5">
            <small className="text-[0.68rem] font-bold tracking-[0.08em] text-fg-subtle uppercase">Établissement</small>
            <strong className="truncate text-[0.82rem] font-bold text-fg">{etablissement.data?.sigle ?? etablissement.data?.nom ?? 'EPO'}</strong>
          </span>
        </div>

        <nav aria-label={t('navigation.principale')} className="flex-1 overflow-y-auto py-4 [scrollbar-width:thin]">
          {groupes.map((groupe, index) => (
            <div key={groupe.titre ?? index} className="mb-4 grid gap-[3px]">
              <p className={cn('truncate px-[11px] pb-1.5 text-xs font-extrabold tracking-[0.1em] text-fg-subtle uppercase', replie && 'lg:sr-only')}>
                {groupe.titre ?? `Espace ${utilisateur.type_profil.libelle.toLowerCase()}`}
              </p>
              {groupe.liens.map(({ to, libelle, icone: Icone, phase }) => (
                <NavLink
                  key={to}
                  to={to}
                  end={to === '/'}
                  title={replie ? libelle : undefined}
                  onClick={() => {
                    setMenuOuvert(false)
                  }}
                  className={({ isActive }) =>
                    cn(
                      'relative flex min-h-[37px] items-center gap-2.5 rounded-[9px] border px-[11px] text-[0.86rem] font-semibold transition-colors',
                      isActive
                        ? 'border-forest/10 bg-forest-soft text-forest-deep [&_svg]:text-forest'
                        : 'border-transparent text-fg-muted hover:bg-surface-muted hover:text-fg',
                      replie && 'lg:justify-center lg:px-0',
                    )
                  }
                >
                  <Icone aria-hidden className="size-[18px] shrink-0" />
                  <span className={cn('min-w-0 flex-1 truncate', replie && 'lg:sr-only')}>{libelle}</span>
                  {phase ? (
                    <span
                      className={cn('shrink-0 rounded-full bg-amber-soft px-1.5 py-0.5 text-[10px] font-bold text-warning', replie && 'lg:hidden')}
                      title={`Prévu en phase ${phase}`}
                    >
                      bientôt
                    </span>
                  ) : null}
                </NavLink>
              ))}
            </div>
          ))}
        </nav>

        <div className={cn('flex items-center gap-2.5 border-t border-border px-1 pt-2.5', replie && 'lg:flex-col')}>
          <span className="grid size-[34px] shrink-0 place-items-center rounded-full bg-forest-soft text-[0.8rem] font-extrabold text-forest" aria-hidden>
            {initiales(utilisateur.prenom, utilisateur.nom)}
          </span>
          <span className={cn('grid min-w-0 flex-1 gap-0.5', replie && 'lg:hidden')}>
            <strong className="truncate text-[0.8rem] text-fg">{utilisateur.nom_complet}</strong>
            <small className="truncate text-xs text-fg-subtle">{espace}</small>
          </span>
          <button
            type="button"
            onClick={seDeconnecter}
            disabled={logout.isPending}
            aria-label={t('navigation.deconnexion')}
            title={t('navigation.deconnexion')}
            className="grid size-[27px] place-items-center rounded-[7px] border border-transparent text-fg-subtle hover:border-border hover:bg-surface-muted hover:text-danger"
          >
            <LogOut aria-hidden className="size-4" />
          </button>
        </div>
      </aside>

      <div className={cn('flex min-h-screen min-w-0 flex-1 flex-col transition-[margin] duration-200 lg:ml-[258px]', replie && 'lg:ml-[76px]')}>
        <header className="sticky top-0 z-20 flex h-[61px] items-center gap-3 border-b border-border bg-surface/90 px-4 backdrop-blur-lg sm:px-6 lg:px-9">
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
          <nav aria-label="Fil d'Ariane" className="min-w-0 truncate text-[0.82rem] font-semibold text-fg-subtle">
            <span className="hidden sm:inline">Espace {espace.toLowerCase()}</span>
            {rubrique ? (
              <>
                <span aria-hidden className="hidden px-2 sm:inline">
                  /
                </span>
                <strong className="font-bold text-fg-muted">{rubrique}</strong>
              </>
            ) : null}
          </nav>

          <div className="ml-auto flex items-center gap-1.5 sm:gap-3">
            <ThemeToggle />
            <NotificationBell />
            <span aria-hidden className="hidden h-5 w-px bg-border sm:block" />
            <MenuCompte initiales={initiales(utilisateur.prenom, utilisateur.nom)} nom={utilisateur.nom_complet} espace={espace} onDeconnexion={seDeconnecter} />
          </div>
        </header>

        <main className="mx-auto w-full max-w-[1320px] flex-1 px-4 py-6 sm:px-6 lg:px-9 lg:py-7">
          <Outlet />
        </main>

        <footer className="flex flex-col gap-1 px-4 pb-4 text-xs text-fg-subtle sm:flex-row sm:justify-between sm:px-9">
          <span>© {new Date().getFullYear()} {etablissement.data?.nom ?? 'École Polytechnique de Ouagadougou'}</span>
          <span>EPOTracer · suivi des projets tutorés</span>
        </footer>
      </div>
    </div>
  )
}

const TITRES: Record<string, string> = { '/profil': 'Mon profil', '/notifications': 'Notifications', '/sujets/nouveau': 'Nouvelle fiche de projet' }

function MenuCompte({ initiales, nom, espace, onDeconnexion }: { initiales: string; nom: string; espace: string; onDeconnexion: () => void }) {
  const [ouvert, setOuvert] = useState(false)
  const zone = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!ouvert) return
    const fermer = (e: MouseEvent | KeyboardEvent) => {
      if (e instanceof KeyboardEvent ? e.key === 'Escape' : !zone.current?.contains(e.target as Node)) setOuvert(false)
    }
    document.addEventListener('mousedown', fermer)
    document.addEventListener('keydown', fermer)
    return () => {
      document.removeEventListener('mousedown', fermer)
      document.removeEventListener('keydown', fermer)
    }
  }, [ouvert])

  return (
    <div ref={zone} className="relative">
      <button
        type="button"
        aria-expanded={ouvert}
        aria-haspopup="menu"
        aria-label={`Menu du compte de ${nom}`}
        onClick={() => {
          setOuvert(!ouvert)
        }}
        className="flex min-h-11 items-center gap-2 rounded-[9px] border border-transparent p-1 hover:border-border hover:bg-surface-muted"
      >
        <span aria-hidden className="grid size-8 place-items-center rounded-full bg-forest-soft text-xs font-extrabold text-forest">
          {initiales}
        </span>
        <span className="hidden flex-col text-left leading-tight sm:flex">
          <span className="text-[0.82rem] font-bold text-fg">{nom}</span>
          <span className="text-xs text-fg-subtle">{espace}</span>
        </span>
      </button>
      {ouvert ? (
        <div role="menu" className="absolute top-[calc(100%+6px)] right-0 z-50 grid min-w-[200px] rounded-[10px] border border-border bg-surface p-1.5 shadow-float">
          <Link
            role="menuitem"
            to="/profil"
            onClick={() => {
              setOuvert(false)
            }}
            className="flex min-h-10 items-center gap-2.5 rounded-[7px] px-2.5 text-[0.85rem] font-semibold text-fg-muted hover:bg-surface-muted hover:text-fg"
          >
            <UserRound aria-hidden className="size-4" />
            Mon profil
          </Link>
          <button
            role="menuitem"
            type="button"
            onClick={onDeconnexion}
            className="flex min-h-10 items-center gap-2.5 rounded-[7px] px-2.5 text-left text-[0.85rem] font-semibold text-fg-muted hover:bg-danger-soft hover:text-danger"
          >
            <LogOut aria-hidden className="size-4" />
            Se déconnecter
          </button>
        </div>
      ) : null}
    </div>
  )
}
