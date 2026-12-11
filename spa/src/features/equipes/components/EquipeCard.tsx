import { BookOpenText, Crown, GraduationCap, LogOut, MailX, Pencil, Trash2, UserMinus, UserPlus, UsersRound } from 'lucide-react'
import { Avatar, Badge, Button, IconButton } from '@/components/ui'
import { cn } from '@/lib/cn'
import { formatDateCourte } from '@/lib/format'
import type { Equipe, MembreEquipe } from '../types'

export type ActionEquipe =
  | { type: 'inviter' | 'renommer' | 'dissoudre' | 'quitter'; equipe: Equipe }
  | { type: 'chef' | 'retirer'; equipe: Equipe; membre: MembreEquipe }
  | { type: 'annuler'; equipe: Equipe; invitation: Equipe['invitations'][number] }

interface EquipeCardProps {
  equipe: Equipe
  /** Carte unique : disposition étendue sur toute la largeur. */
  large?: boolean
  onAction?: (action: ActionEquipe) => void
  lectureSeule?: boolean
}

/** Carte d'équipe : chef, membres, encadrants, sujet, places restantes et actions du chef. */
export function EquipeCard({ equipe, large = false, onAction, lectureSeule = false }: EquipeCardProps) {
  const agir = (action: ActionEquipe) => () => onAction?.(action)
  const chef = equipe.je_suis_chef && !lectureSeule
  const occupees = equipe.membres.length + equipe.invitations.length

  return (
    <article
      aria-label={`Équipe ${equipe.nom}`}
      className="apparition flex min-w-0 flex-col overflow-hidden rounded-xl border border-border bg-surface shadow-card transition-shadow hover:shadow-card-hover"
    >
      <header className="relative flex items-start gap-3 bg-gradient-to-br from-forest-soft to-surface px-5 pt-5 pb-4">
        <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-forest text-on-primary shadow-card">
          <UsersRound aria-hidden className="size-6" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <h2 className="truncate text-[1.1rem] font-extrabold tracking-[-0.02em] text-fg">{equipe.nom}</h2>
          <div className="flex flex-wrap items-center gap-1.5">
            <Badge tone="primary">{equipe.type_projet.code}</Badge>
            {equipe.classe ? <Badge tone="info">{`${equipe.classe.filiere} · ${equipe.classe.nom}`}</Badge> : null}
            <span className="text-xs text-fg-subtle">Année {equipe.annee}</span>
          </div>
        </div>
        {chef ? (
          <div className="flex gap-0.5">
            <IconButton label={`Renommer l'équipe ${equipe.nom}`} onClick={agir({ type: 'renommer', equipe })}>
              <Pencil aria-hidden className="size-4" />
            </IconButton>
            <IconButton label={`Dissoudre l'équipe ${equipe.nom}`} onClick={agir({ type: 'dissoudre', equipe })}>
              <Trash2 aria-hidden className="size-4 text-danger" />
            </IconButton>
          </div>
        ) : null}
      </header>

      <div className={cn('grid flex-1 gap-5 px-5 py-4', large && 'md:grid-cols-[1.3fr_1fr]')}>
        <section aria-label="Membres" className="flex flex-col gap-2">
          <div className="flex items-center justify-between">
            <h3 className="text-xs font-extrabold tracking-[0.08em] text-fg-subtle uppercase">
              Membres · {equipe.membres.length}/{equipe.taille_max}
            </h3>
            {chef && equipe.places_restantes > 0 ? (
              <Button size="sm" variant="secondary" icon={<UserPlus aria-hidden className="size-4" />} onClick={agir({ type: 'inviter', equipe })}>
                Inviter
              </Button>
            ) : null}
          </div>
          <ul className="flex flex-col gap-1">
            {equipe.membres.map((m) => (
              <li key={m.id} className="group flex items-center gap-2.5 rounded-lg px-1.5 py-1.5 hover:bg-surface-muted">
                <Avatar prenom={m.prenom} nom={m.nom} />
                <span className="flex min-w-0 flex-1 flex-col leading-tight">
                  <span className="truncate text-[0.88rem] font-bold text-fg">
                    {m.nom_complet}
                    {m.moi ? <span className="font-medium text-fg-subtle"> (vous)</span> : null}
                  </span>
                  <span className="text-xs text-fg-subtle">membre depuis le {formatDateCourte(m.depuis)}</span>
                </span>
                {m.role.code === 'CHEF' ? (
                  <Badge tone="warning" icon={<Crown aria-hidden className="size-3" />}>
                    Chef
                  </Badge>
                ) : chef ? (
                  <span className="flex gap-0.5">
                    <IconButton label={`Désigner ${m.nom_complet} comme chef d'équipe`} onClick={agir({ type: 'chef', equipe, membre: m })}>
                      <Crown aria-hidden className="size-4 text-warning" />
                    </IconButton>
                    <IconButton label={`Retirer ${m.nom_complet} de l'équipe`} onClick={agir({ type: 'retirer', equipe, membre: m })}>
                      <UserMinus aria-hidden className="size-4 text-danger" />
                    </IconButton>
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
          {equipe.invitations.length > 0 ? (
            <div className="mt-1 flex flex-col gap-1 rounded-lg border border-dashed border-border-strong p-2">
              <p className="px-1 text-xs font-bold text-fg-subtle">Invitations en attente</p>
              {equipe.invitations.map((i) => (
                <div key={i.id} className="flex items-center gap-2 px-1 text-[0.84rem] text-fg-muted">
                  <span className="flex-1 truncate">
                    {i.nom_complet} <span className="text-xs text-fg-subtle">· le {formatDateCourte(i.envoyee_le)}</span>
                  </span>
                  {chef ? (
                    <IconButton label={`Annuler l'invitation de ${i.nom_complet}`} onClick={agir({ type: 'annuler', equipe, invitation: i })}>
                      <MailX aria-hidden className="size-4" />
                    </IconButton>
                  ) : null}
                </div>
              ))}
            </div>
          ) : null}
          {equipe.places_restantes === 0 && occupees >= equipe.taille_max ? <p className="text-xs text-fg-subtle">Équipe complète.</p> : null}
        </section>

        <div className="flex flex-col gap-3">
          <section aria-label="Encadrement" className="rounded-[10px] border border-border bg-surface-muted p-3">
            <h3 className="mb-1.5 flex items-center gap-1.5 text-xs font-extrabold tracking-[0.08em] text-fg-subtle uppercase">
              <GraduationCap aria-hidden className="size-3.5" />
              Encadrement
            </h3>
            {equipe.encadrants.length ? (
              <ul className="flex flex-col gap-1 text-[0.86rem]">
                {equipe.encadrants.map((e) => (
                  <li key={e.id}>
                    {e.role} · <strong className="font-bold">{e.nom_complet}</strong>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-[0.84rem] text-fg-muted">L'encadrant sera connu dès que l'équipe aura choisi son sujet.</p>
            )}
          </section>
          <section aria-label="Sujet" className="rounded-[10px] border border-border bg-surface-muted p-3">
            <h3 className="mb-1.5 flex items-center gap-1.5 text-xs font-extrabold tracking-[0.08em] text-fg-subtle uppercase">
              <BookOpenText aria-hidden className="size-3.5" />
              Sujet
            </h3>
            <p className="text-[0.84rem] text-fg-muted">{equipe.sujet ? equipe.sujet.titre : 'Pas encore choisi.'}</p>
          </section>
        </div>
      </div>

      {!lectureSeule && !equipe.je_suis_chef ? (
        <footer className="flex justify-end border-t border-border px-5 py-3">
          <Button size="sm" variant="ghost" icon={<LogOut aria-hidden className="size-4" />} onClick={agir({ type: 'quitter', equipe })}>
            Quitter l'équipe
          </Button>
        </footer>
      ) : null}
    </article>
  )
}
