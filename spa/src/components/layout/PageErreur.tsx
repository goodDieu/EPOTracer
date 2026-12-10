import type { ReactNode } from 'react'
import { ArrowLeft, House, LogIn, RotateCw } from 'lucide-react'
import { Link, useNavigate } from 'react-router'
import {
  IllustrationErreurServeur,
  IllustrationHorsLigne,
  IllustrationInterdit,
  IllustrationIntrouvable,
  IllustrationMaintenance,
  IllustrationSessionExpiree,
} from '@/components/illustrations/Illustrations'

export type TypeErreur = 'introuvable' | 'interdit' | 'serveur' | 'session' | 'hors-ligne' | 'maintenance'

const CONTENUS: Record<TypeErreur, { code: string; titre: string; message: string; illustration: ReactNode }> = {
  introuvable: {
    code: '404',
    titre: 'Page introuvable',
    message: "L'adresse demandée n'existe pas ou a été déplacée. Vérifiez le lien ou revenez au tableau de bord.",
    illustration: <IllustrationIntrouvable />,
  },
  interdit: {
    code: '403',
    titre: 'Accès réservé',
    message: "Cette rubrique ne fait pas partie de votre espace. Si vous pensez qu'il s'agit d'une erreur, contactez l'administration.",
    illustration: <IllustrationInterdit />,
  },
  serveur: {
    code: '500',
    titre: 'Un incident est survenu',
    message: "Le serveur n'a pas pu traiter la demande. Réessayez dans un instant ; si le problème persiste, prévenez l'administration.",
    illustration: <IllustrationErreurServeur />,
  },
  session: {
    code: '419',
    titre: 'Session expirée',
    message: 'Par sécurité, votre session a pris fin après une période d’inactivité. Reconnectez-vous pour reprendre où vous en étiez.',
    illustration: <IllustrationSessionExpiree />,
  },
  'hors-ligne': {
    code: 'Hors ligne',
    titre: 'Connexion interrompue',
    message: 'Votre appareil ne parvient pas à joindre EPOTracer. Vérifiez votre connexion internet puis réessayez.',
    illustration: <IllustrationHorsLigne />,
  },
  maintenance: {
    code: '503',
    titre: 'Maintenance en cours',
    message: 'EPOTracer est momentanément indisponible pour une opération de maintenance. Merci de réessayer dans quelques minutes.',
    illustration: <IllustrationMaintenance />,
  },
}

const bouton = 'inline-flex min-h-10 items-center gap-2 rounded-lg border px-4 text-[0.9rem] font-bold'

/** Page d'état illustrée : 404, 403, 500, session expirée, hors ligne, maintenance. */
export function PageErreur({ type, pleinEcran = false, onRessayer }: { type: TypeErreur; pleinEcran?: boolean; onRessayer?: () => void }) {
  const navigate = useNavigate()
  const c = CONTENUS[type]
  return (
    <section aria-labelledby="titre-erreur" className={pleinEcran ? 'flex min-h-screen items-center justify-center bg-paper p-6' : 'flex min-h-[60vh] items-center justify-center p-4'}>
      <div className="flex max-w-xl flex-col items-center gap-5 text-center">
        {c.illustration}
        <p className="text-xs font-extrabold tracking-[0.12em] text-forest uppercase">{c.code}</p>
        <h1 id="titre-erreur" className="text-[clamp(1.5rem,2.4vw,2rem)] font-extrabold tracking-[-0.03em] text-fg">
          {c.titre}
        </h1>
        <p className="text-[0.95rem] text-fg-muted">{c.message}</p>
        <div className="flex flex-wrap justify-center gap-2">
          {type === 'session' ? (
            <Link to="/connexion" className={`${bouton} border-forest bg-forest text-on-primary hover:bg-forest-deep`}>
              <LogIn aria-hidden className="size-4" />
              Se reconnecter
            </Link>
          ) : (
            <>
              {onRessayer || type === 'serveur' || type === 'hors-ligne' || type === 'maintenance' ? (
                <button
                  type="button"
                  onClick={
                    onRessayer ??
                    (() => {
                      window.location.reload()
                    })
                  }
                  className={`${bouton} border-forest bg-forest text-on-primary hover:bg-forest-deep`}
                >
                  <RotateCw aria-hidden className="size-4" />
                  Réessayer
                </button>
              ) : null}
              <Link
                to="/"
                className={`${bouton} ${type === 'introuvable' || type === 'interdit' ? 'border-forest bg-forest text-on-primary hover:bg-forest-deep' : 'border-border bg-surface text-fg-muted hover:bg-surface-muted hover:text-fg'}`}
              >
                <House aria-hidden className="size-4" />
                Tableau de bord
              </Link>
              <button
                type="button"
                onClick={() => {
                  void navigate(-1)
                }}
                className={`${bouton} border-border bg-surface text-fg-muted hover:bg-surface-muted hover:text-fg`}
              >
                <ArrowLeft aria-hidden className="size-4" />
                Page précédente
              </button>
            </>
          )}
        </div>
      </div>
    </section>
  )
}
