import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarRange, ChevronLeft, ChevronRight, LogOut, Menu, Settings2, ShieldCheck, UserRound, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router'
import { ME_KEY, useLogout, useUtilisateur } from '@/features/auth/hooks'
import { FilAriane, FilArianeProvider } from './FilAriane'
import type { Utilisateur } from '@/features/auth/types'
import { compteApi } from '@/features/compte/api'
import { PREFERENCES_DEFAUT, useAppliquerPreferences } from '@/features/compte/preferences'
import { NotificationBell } from '@/features/notifications/NotificationBell'
import { api } from '@/lib/api'
import { cn } from '@/lib/cn'
import { useMediaQuery } from '@/lib/useMediaQuery'
import { navigationPour, type GroupeNavigation } from './navigation'
import { ThemeToggle } from './ThemeToggle'

const LARGEUR = 'w-[288px]'
const RAIL = 'w-[80px]'

function initiales(nomComplet: string): string {
  const mots = nomComplet.trim().split(/\s+/).filter(Boolean)
  return ((mots[0]?.charAt(0) ?? '') + (mots.length > 1 ? (mots[mots.length - 1]?.charAt(0) ?? '') : '')).toUpperCase()
}

/** Rubrique active (et son groupe) : la plus longue adresse du menu qui préfixe l'adresse courante. */
function rubriqueActive(groupes: GroupeNavigation[], chemin: string) {
  let meilleure: { groupe: string | undefined; libelle: string; longueur: number } | null = null
  for (const g of groupes) {
    for (const l of g.liens) {
      const base = l.to.split('?')[0] ?? l.to
      const correspond = base === '/' ? chemin === '/' : chemin === base || chemin.startsWith(`${base}/`)
      if (correspond && (meilleure === null || base.length > meilleure.longueur)) meilleure = { groupe: g.titre, libelle: l.libelle, longueur: base.length }
    }
  }
  return meilleure
}

const TITRES: [RegExp, string][] = [
  [/^\/profil$/, 'Mon profil'],
  [/^\/securite$/, 'Sécurité et sessions'],
  [/^\/preferences$/, 'Préférences'],
  [/^\/notifications$/, 'Notifications'],
  [/^\/sujets\/nouveau$/, 'Nouvelle fiche de projet'],
  [/^\/sujets\//, 'Fiche de sujet'],
  [/^\/projets\//, 'Espace projet'],
]

/**
 * Ossature de l'application (reprise de la v1) : menu latéral par profil, barre supérieure avec fil d'Ariane,
 * notifications et menu du compte. Téléphone : tiroir ; tablette : rail d'icônes dépliable ; bureau : menu repliable.
 */
export function AppShell() {
  const { t } = useTranslation()
  const utilisateur = useUtilisateur()
  const client = useQueryClient()
  const logout = useLogout()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const bureau = useMediaQuery('(min-width: 1024px)')
  const tablette = useMediaQuery('(min-width: 768px)') && !bureau
  const preferences = { ...PREFERENCES_DEFAUT, ...utilisateur.preferences }
  useAppliquerPreferences(preferences)

  const [tiroir, setTiroir] = useState(false)
  const [replie, setReplie] = useState(preferences.menu_replie)
  const compact = bureau ? replie : tablette ? !tiroir : false
  const superpose = (!bureau && tiroir) || false
  const groupes = navigationPour(utilisateur)
  const active = rubriqueActive(groupes, pathname)
  const titre = active?.libelle ?? TITRES.find(([motif]) => motif.test(pathname))?.[1]
  const espace = utilisateur.chef_departement ? 'Chef de département' : utilisateur.type_profil.libelle

  const etablissement = useQuery({
    queryKey: ['etablissement', 'public'],
    queryFn: async () => (await api.get<{ data: { nom: string; sigle: string | null; annee_ouverte: string | null } }>('/etablissement')).data,
    staleTime: 10 * 60_000,
  })

  const enregistrer = useMutation({
    mutationFn: compteApi.enregistrerPreferences,
    onSuccess: (r) => {
      client.setQueryData<Utilisateur>(ME_KEY, (u) => (u ? { ...u, preferences: r.data } : u))
    },
  })

  // Le tiroir se ferme à chaque navigation (clic sur un lien) et avec la touche Échap.
  useEffect(() => {
    if (!tiroir) return
    const echap = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setTiroir(false)
    }
    document.addEventListener('keydown', echap)
    return () => {
      document.removeEventListener('keydown', echap)
    }
  }, [tiroir])

  const basculerRepli = () => {
    if (!bureau) {
      setTiroir(!tiroir)
      return
    }
    setReplie(!replie)
    enregistrer.mutate({ menu_replie: !replie })
  }

  const seDeconnecter = () => {
    logout.mutate(undefined, {
      onSettled: () => {
        void navigate('/connexion', { replace: true })
      },
    })
  }

  return (
    <FilArianeProvider>
      <div className="flex min-h-screen bg-paper">
      {superpose ? (
        <button
          type="button"
          aria-label={t('navigation.fermerMenu')}
          className="fixed inset-0 z-30 bg-[rgb(16_25_35/45%)]"
          onClick={() => {
            setTiroir(false)
          }}
        />
      ) : null}

      <aside
        id="menu-principal"
        aria-label="Menu latéral"
        className={cn(
          'fixed inset-y-0 left-0 z-40 flex flex-col border-r border-border bg-surface pt-[18px] pb-3 transition-[transform,width] duration-200',
          compact ? `${RAIL} px-2` : `${LARGEUR} px-4`,
          !bureau && !tablette && !tiroir ? '-translate-x-full' : 'translate-x-0',
          superpose && 'shadow-float',
        )}
      >
        <div className={cn('relative flex h-[49px] items-center px-1', compact ? 'justify-center' : 'justify-between')}>
          <Link to="/" className="flex items-center gap-2.5" aria-label="EPOTracer, tableau de bord">
            <span className="grid size-[38px] shrink-0 place-items-center overflow-hidden rounded-[11px] border border-border bg-white">
              <img src="/logo_epo.jpeg" alt="" className="size-full object-cover" />
            </span>
            {compact ? null : (
              <span className="leading-tight">
                <strong className="block text-base font-extrabold tracking-[-0.5px] text-fg">EPOTracer</strong>
                <small className="text-xs font-semibold tracking-[0.03em] text-fg-subtle">Atelier des projets</small>
              </span>
            )}
          </Link>
          {!bureau && !tablette ? (
            <button
              type="button"
              aria-label={t('navigation.fermerMenu')}
              className="grid size-9 place-items-center rounded-lg text-fg-muted hover:bg-surface-muted hover:text-fg"
              onClick={() => {
                setTiroir(false)
              }}
            >
              <X aria-hidden className="size-5" />
            </button>
          ) : (
            <button
              type="button"
              onClick={basculerRepli}
              aria-label={compact ? 'Déplier le menu' : 'Replier le menu'}
              title={compact ? 'Déplier le menu' : 'Replier le menu'}
              aria-controls="menu-principal"
              aria-expanded={!compact}
              className={cn('grid size-7 place-items-center rounded-lg border border-border bg-surface text-fg-subtle hover:text-fg', compact && 'absolute -right-[22px] shadow-card')}
            >
              {compact ? <ChevronRight aria-hidden className="size-4" /> : <ChevronLeft aria-hidden className="size-4" />}
            </button>
          )}
        </div>

        <nav aria-label={t('navigation.principale')} className="mt-4 flex-1 overflow-y-auto py-2 [scrollbar-width:thin]">
          {groupes.map((groupe, index) => (
            <div key={groupe.titre ?? index} className="mb-4 grid gap-1">
              {compact ? (
                index > 0 ? (
                  <hr className="mx-3 mb-2 border-border" />
                ) : null
              ) : (
                <p className="truncate px-3 pb-1.5 text-xs font-extrabold tracking-[0.1em] text-fg-subtle uppercase">{groupe.titre ?? `Espace ${utilisateur.type_profil.libelle.toLowerCase()}`}</p>
              )}
              {groupe.liens.map(({ to, libelle, icone: Icone }) => {
                const estActif = active?.libelle === libelle && active.groupe === groupe.titre
                return (
                  <NavLink
                    key={to}
                    to={to}
                    end={to === '/'}
                    title={compact ? libelle : undefined}
                    onClick={() => {
                      setTiroir(false)
                    }}
                    aria-current={estActif ? 'page' : undefined}
                    className={cn(
                      'group relative flex min-h-10 items-center gap-3 rounded-[10px] border px-3 text-[0.88rem] font-semibold transition-colors',
                      estActif ? 'border-forest/15 bg-forest-soft text-forest-deep dark:text-forest [&_svg]:text-forest' : 'border-transparent text-fg-muted hover:bg-surface-muted hover:text-fg',
                      compact && 'justify-center px-0',
                    )}
                  >
                    {estActif ? <span aria-hidden className="absolute top-2 bottom-2 left-0 w-1 rounded-r-full bg-forest" /> : null}
                    <Icone aria-hidden className="size-[19px] shrink-0" />
                    {compact ? <span className="sr-only">{libelle}</span> : <span className="min-w-0 flex-1 truncate">{libelle}</span>}
                  </NavLink>
                )
              })}
            </div>
          ))}
        </nav>

        <div
          className={cn('flex items-center gap-2 border-t border-border pt-3 text-xs text-fg-subtle', compact ? 'justify-center' : 'px-2')}
          title={compact ? `Année ${etablissement.data?.annee_ouverte ?? 'non ouverte'}` : undefined}
        >
          <CalendarRange aria-hidden className="size-4 shrink-0" />
          {compact ? null : (
            <span className="truncate">
              {etablissement.data?.annee_ouverte ? `Année ${etablissement.data.annee_ouverte}` : 'Aucune année ouverte'} · {etablissement.data?.sigle ?? 'EPO'}
            </span>
          )}
        </div>
      </aside>

      <div className={cn('flex min-h-screen min-w-0 flex-1 flex-col transition-[margin] duration-200', bureau ? (replie ? 'ml-[80px]' : 'ml-[288px]') : tablette ? 'ml-[80px]' : 'ml-0')}>
        <header className="sticky top-0 z-20 flex h-[61px] items-center gap-3 border-b border-border bg-surface/90 px-4 backdrop-blur-lg sm:px-6 lg:px-9">
          {!bureau && !tablette ? (
            <button
              type="button"
              aria-label={t('navigation.ouvrirMenu')}
              aria-expanded={tiroir}
              aria-controls="menu-principal"
              className="grid size-9 place-items-center rounded-lg text-fg-muted hover:bg-surface-muted hover:text-fg"
              onClick={() => {
                setTiroir(true)
              }}
            >
              <Menu aria-hidden className="size-5" />
            </button>
          ) : null}
          <p className="min-w-0 truncate text-[0.82rem] font-semibold text-fg-subtle">
            <span className="hidden sm:inline">{active?.groupe ?? `Espace ${espace.toLowerCase()}`}</span>
            {titre ? (
              <>
                <span aria-hidden className="hidden px-2 sm:inline">
                  /
                </span>
                <strong className="font-bold text-fg-muted">
                  {titre}
                </strong>
              </>
            ) : null}
          </p>

          <div className="ml-auto flex items-center gap-1.5 sm:gap-3">
            <ThemeToggle
              onChange={(theme) => {
                enregistrer.mutate({ theme: theme === 'dark' ? 'sombre' : 'clair' })
              }}
            />
            <NotificationBell />
            <span aria-hidden className="hidden h-5 w-px bg-border sm:block" />
            <MenuCompte utilisateur={utilisateur} espace={espace} onDeconnexion={seDeconnecter} />
          </div>
        </header>

        <main id="contenu" className="mx-auto w-full max-w-[1320px] min-w-0 flex-1 px-4 py-6 sm:px-6 lg:px-9 lg:py-7">
          <FilAriane utilisateur={utilisateur} />
          <Outlet />
        </main>

        <footer className="flex flex-col gap-1 px-4 pb-4 text-xs text-fg-subtle sm:flex-row sm:justify-between sm:px-9">
          <span>
            © {new Date().getFullYear()} {etablissement.data?.nom ?? 'École Polytechnique de Ouagadougou'}
          </span>
          <span>EPOTracer · suivi des projets tutorés</span>
        </footer>
      </div>
      </div>
    </FilArianeProvider>
  )
}

/** Menu du compte : avatar aux initiales (nom complet au survol), puis profil, sécurité, préférences, déconnexion. */
function MenuCompte({ utilisateur, espace, onDeconnexion }: { utilisateur: Utilisateur; espace: string; onDeconnexion: () => void }) {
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

  const lien = 'flex min-h-10 items-center gap-2.5 rounded-[7px] px-2.5 text-[0.86rem] font-semibold text-fg-muted hover:bg-surface-muted hover:text-fg'
  const fermer = () => {
    setOuvert(false)
  }

  return (
    <div ref={zone} className="group relative">
      <button
        type="button"
        aria-expanded={ouvert}
        aria-haspopup="menu"
        aria-label={`Menu du compte de ${utilisateur.nom_complet}`}
        onClick={() => {
          setOuvert(!ouvert)
        }}
        className="grid size-10 place-items-center rounded-full border-2 border-transparent bg-forest-soft text-[0.82rem] font-extrabold text-forest hover:border-forest/40 aria-expanded:border-forest"
      >
        <span aria-hidden>{initiales(utilisateur.nom_complet)}</span>
      </button>
      {ouvert ? null : (
        <span
          role="tooltip"
          className="pointer-events-none absolute top-[calc(100%+8px)] right-0 z-50 hidden rounded-lg bg-fg px-2.5 py-1.5 text-xs font-semibold whitespace-nowrap text-paper shadow-float group-focus-within:block group-hover:block"
        >
          {utilisateur.nom_complet}
        </span>
      )}
      {ouvert ? (
        <div role="menu" aria-label="Compte" className="absolute top-[calc(100%+8px)] right-0 z-50 grid w-[min(280px,calc(100vw-2rem))] rounded-xl border border-border bg-surface p-1.5 shadow-float">
          <div className="flex items-center gap-3 border-b border-border px-2.5 pt-1.5 pb-3">
            <span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-full bg-forest-soft text-sm font-extrabold text-forest">
              {initiales(utilisateur.nom_complet)}
            </span>
            <span className="grid min-w-0">
              <strong className="truncate text-[0.9rem] text-fg">{utilisateur.nom_complet}</strong>
              <span className="truncate text-xs text-fg-subtle">{espace}</span>
              <span className="truncate text-xs text-fg-subtle">{utilisateur.email}</span>
            </span>
          </div>
          <div className="grid gap-0.5 py-1.5">
            <Link role="menuitem" to="/profil" onClick={fermer} className={lien}>
              <UserRound aria-hidden className="size-4" />
              Mon profil
            </Link>
            <Link role="menuitem" to="/securite" onClick={fermer} className={lien}>
              <ShieldCheck aria-hidden className="size-4" />
              Sécurité et sessions
            </Link>
            <Link role="menuitem" to="/preferences" onClick={fermer} className={lien}>
              <Settings2 aria-hidden className="size-4" />
              Préférences
            </Link>
          </div>
          <button
            role="menuitem"
            type="button"
            onClick={onDeconnexion}
            className="flex min-h-10 items-center gap-2.5 rounded-[7px] border-t border-border px-2.5 pt-1 text-left text-[0.86rem] font-semibold text-danger hover:bg-danger-soft"
          >
            <LogOut aria-hidden className="size-4" />
            Se déconnecter
          </button>
        </div>
      ) : null}
    </div>
  )
}
