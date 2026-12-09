import {
  BadgeCheck,
  BookOpenText,
  Boxes,
  Briefcase,
  Building2,
  CalendarClock,
  CalendarRange,
  ClipboardCheck,
  FileStack,
  FolderKanban,
  GraduationCap,
  HandCoins,
  History,
  Landmark,
  LayoutDashboard,
  Library,
  Lightbulb,
  ListChecks,
  NotebookPen,
  PackageOpen,
  PiggyBank,
  Presentation,
  ReceiptText,
  ScrollText,
  ShoppingCart,
  Truck,
  UserCog,
  UsersRound,
  Wallet,
  type LucideIcon,
} from 'lucide-react'
import type { Utilisateur } from '@/features/auth/types'

export interface LienNavigation {
  to: string
  libelle: string
  icone: LucideIcon
  /** Phase de livraison prévue pour une rubrique pas encore disponible. */
  phase?: number
}

export interface GroupeNavigation {
  titre?: string
  liens: LienNavigation[]
}

const tableauDeBord: LienNavigation = { to: '/', libelle: 'Tableau de bord', icone: LayoutDashboard }

/** Menus propres à chaque acteur (et à la fonction de chef de département). */
export function navigationPour(utilisateur: Utilisateur): GroupeNavigation[] {
  switch (utilisateur.type_profil.code) {
    case 'ETUDIANT':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/equipes', libelle: 'Mes équipes', icone: UsersRound },
            { to: '/sujets', libelle: 'Sujets du département', icone: BookOpenText, phase: 4 },
            { to: '/idees', libelle: 'Mes idées', icone: Lightbulb, phase: 4 },
            { to: '/projets-anterieurs', libelle: 'Projets antérieurs', icone: History, phase: 5 },
            { to: '/reunions', libelle: 'Réunions et comptes rendus', icone: CalendarClock, phase: 5 },
            { to: '/listes-achat', libelle: "Listes d'achat", icone: ShoppingCart, phase: 6 },
          ],
        },
      ]
    case 'ENSEIGNANT': {
      const groupes: GroupeNavigation[] = [
        {
          liens: [
            tableauDeBord,
            { to: '/mes-sujets', libelle: 'Mes sujets', icone: NotebookPen, phase: 4 },
            { to: '/sujets-departement', libelle: 'Sujets du département', icone: Library, phase: 4 },
            { to: '/equipes-encadrees', libelle: 'Équipes encadrées', icone: GraduationCap, phase: 4 },
            { to: '/reunions', libelle: 'Réunions et comptes rendus', icone: CalendarClock, phase: 5 },
            { to: '/projets-anterieurs', libelle: 'Projets antérieurs', icone: History, phase: 5 },
          ],
        },
      ]
      if (utilisateur.chef_departement) {
        groupes.push({
          titre: `Département ${utilisateur.chef_departement.departement}`,
          liens: [
            { to: '/equipes-departement', libelle: 'Équipes du département', icone: UsersRound },
            { to: '/validation-sujets', libelle: 'Validation des sujets', icone: ClipboardCheck, phase: 4 },
            { to: '/echeances', libelle: 'Échéances', icone: CalendarRange, phase: 5 },
            { to: '/soutenances', libelle: 'Soutenances', icone: Presentation, phase: 5 },
            { to: '/depenses-departement', libelle: 'Dépenses du département', icone: Wallet, phase: 6 },
            { to: '/demandes-entreprises', libelle: 'Demandes des entreprises', icone: Briefcase },
          ],
        })
      }
      return groupes
    }
    case 'ADMINISTRATEUR':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/utilisateurs', libelle: 'Utilisateurs', icone: UserCog },
            { to: '/liste-officielle', libelle: 'Liste officielle', icone: ListChecks },
            { to: '/organisation', libelle: 'Organisation', icone: Building2 },
            { to: '/equipes-departement', libelle: 'Équipes', icone: UsersRound },
            { to: '/etablissement', libelle: 'Établissement', icone: Landmark },
            { to: '/demandes-entreprises', libelle: 'Demandes des entreprises', icone: Briefcase },
            { to: '/journal-audit', libelle: "Journal d'audit", icone: ScrollText },
          ],
        },
      ]
    case 'CSAF':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/listes-achat', libelle: "Listes d'achat à traiter", icone: ShoppingCart, phase: 6 },
            { to: '/budgets', libelle: 'Budgets et dépenses', icone: PiggyBank, phase: 6 },
            { to: '/rapports-financiers', libelle: 'Rapports financiers', icone: ReceiptText, phase: 7 },
          ],
        },
      ]
    case 'RESPONSABLE_LABORATOIRE':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/inventaire', libelle: 'Inventaire', icone: Boxes, phase: 6 },
            { to: '/prets', libelle: 'Remises et restitutions', icone: PackageOpen, phase: 6 },
            { to: '/approvisionnements', libelle: 'Approvisionnements', icone: Truck, phase: 6 },
          ],
        },
      ]
    case 'ENTREPRISE':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/propositions', libelle: 'Propositions de sujets', icone: HandCoins, phase: 7 },
            { to: '/projets-suivis', libelle: 'Projets suivis', icone: FolderKanban, phase: 7 },
            { to: '/documents-partages', libelle: 'Documents partagés', icone: FileStack, phase: 7 },
          ],
        },
      ]
  }
}

/** Rubrique (et phase prévue) correspondant à une adresse. */
export function rubriquePour(utilisateur: Utilisateur, chemin: string): LienNavigation | undefined {
  return navigationPour(utilisateur)
    .flatMap((g) => g.liens)
    .find((l) => l.to === chemin)
}

export const ICONE_PROFIL = BadgeCheck
