import { matchPath } from 'react-router'
import type { Utilisateur } from '@/features/auth/types'
import { navigationPour } from './navigation'

/** Un maillon du fil d'Ariane : libellé et lien (absent pour la page courante). */
export interface Maillon {
  libelle: string
  to?: string
}

interface RegleRoute {
  /** Motif react-router de la page. */
  motif: string
  /** Libellé fixe ; sinon nom réel fourni par la page (titre du sujet, du projet…). */
  libelle?: string
  /**
   * Page parente : un chemin (les paramètres du motif y sont remplacés) ou une liste de candidats ;
   * le premier présent dans le menu de l'utilisateur est retenu (le parent dépend du profil).
   */
  parent?: string | string[]
}

/** Libellés des pages hors menu (ou communes à tous les profils). */
const LIBELLES: Record<string, string> = {
  '/profil': 'Mon profil',
  '/securite': 'Sécurité',
  '/preferences': 'Préférences',
  '/notifications': 'Notifications',
  '/exports': 'Rapports et exports',
  '/listes-achat': "Listes d'achat",
  '/rapports-approvisionnement': "Rapports d'approvisionnement",
  '/journal-audit': "Journal d'audit",
  '/grilles-evaluation': "Grilles d'évaluation",
  '/sujets': 'Sujets',
  '/projets-anterieurs': 'Projets antérieurs',
}

const SUJETS = ['/mes-sujets', '/idees', '/propositions', '/sujets-departement', '/validation-sujets', '/sujets']
const PROJETS = ['/equipes', '/equipes-encadrees', '/projets-suivis', '/equipes-departement', '/budgets', '/inventaire']

/** Pages sous le premier niveau, de la plus précise à la plus générale. */
const REGLES: RegleRoute[] = [
  {
    motif: '/sujets/nouveau',
    libelle: 'Proposer un sujet',
    parent: ['/mes-sujets', '/idees', '/propositions', '/sujets'],
  },
  { motif: '/sujets/:id/modifier', libelle: 'Modifier', parent: '/sujets/:id' },
  { motif: '/sujets/:id', parent: SUJETS },
  { motif: '/projets/:id', parent: PROJETS },
  {
    motif: '/projets-anterieurs/gestion',
    libelle: 'Gérer les projets antérieurs',
    parent: '/projets-anterieurs',
  },
  {
    motif: '/projets-anterieurs/archives/nouveau',
    libelle: 'Nouveau projet antérieur',
    parent: '/projets-anterieurs/gestion',
  },
  {
    motif: '/projets-anterieurs/archives/:id/modifier',
    libelle: 'Modifier',
    parent: '/projets-anterieurs/archives/:id',
  },
  { motif: '/projets-anterieurs/archives/:id', parent: '/projets-anterieurs' },
  {
    motif: '/etiquette/:identifiant',
    libelle: 'Étiquette',
    parent: ['/inventaire', '/materiel'],
  },
]

function liensDuMenu(utilisateur: Utilisateur): Map<string, string> {
  const liens = new Map<string, string>()
  for (const groupe of navigationPour(utilisateur)) for (const l of groupe.liens) if (!liens.has(l.to)) liens.set(l.to, l.libelle)
  return liens
}

function remplacer(chemin: string, params: Record<string, string | undefined>): string {
  return chemin.replace(/:([a-z_]+)/gi, (_, cle: string) => params[cle] ?? '')
}

/**
 * Construit le fil d'Ariane d'une adresse : « Accueil » (tableau de bord du profil), puis les pages parentes, puis la
 * page courante (sans lien). Vide sur le tableau de bord et sur une adresse inconnue.
 * `noms` donne les libellés réels des pages à paramètre (titre d'un sujet, d'un projet, d'une archive), par chemin.
 */
export function construireFil(chemin: string, utilisateur: Utilisateur, noms: Record<string, string> = {}): Maillon[] {
  const propre = chemin.replace(/\/+$/, '') || '/'
  if (propre === '/') return []
  const menu = liensDuMenu(utilisateur)
  const chaine: Maillon[] = []
  let courant: string = propre
  for (let garde = 0; courant !== '/' && garde < 6; garde++) {
    const ici = courant
    const regle = REGLES.find((r) => matchPath({ path: r.motif, end: true }, ici))
    if (regle) {
      const params = matchPath({ path: regle.motif, end: true }, ici)?.params ?? {}
      chaine.unshift({ libelle: noms[ici] ?? regle.libelle ?? '…', to: ici })
      const parents = (typeof regle.parent === 'string' ? [regle.parent] : (regle.parent ?? [])).map((p) => remplacer(p, params))
      courant = (parents.length === 1 ? parents[0] : (parents.find((p) => menu.has(p)) ?? parents.at(-1))) ?? '/'
      continue
    }
    const libelle = menu.get(ici) ?? LIBELLES[ici]
    // Page inconnue : rien sur une adresse inconnue, sinon on rattache directement à l'accueil.
    if (libelle === undefined) {
      if (chaine.length === 0) return []
      break
    }
    chaine.unshift({ libelle, to: ici })
    break
  }
  const fil = [{ libelle: 'Accueil', to: '/' }, ...chaine]
  const dernier = fil[fil.length - 1]
  if (dernier) delete dernier.to
  return fil
}
