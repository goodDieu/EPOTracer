import {
  BadgeCheck,
  BookOpenText,
  Boxes,
  Briefcase,
  Building2,
  CalendarClock,
  CalendarRange,
  ClipboardCheck,
  FileSearch,
  FileStack,
  Flag,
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
  PackageSearch,
  PiggyBank,
  Presentation,
  ScrollText,
  ShoppingCart,
  Truck,
  UserCog,
  UsersRound,
  Wallet,
  FileBarChart,
  Handshake,
  ClipboardList,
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
            { to: '/sujets', libelle: 'Sujets du département', icone: BookOpenText },
            { to: '/idees', libelle: 'Mes idées', icone: Lightbulb },
            { to: '/projets-anterieurs', libelle: 'Projets antérieurs', icone: History },
            { to: '/reunions', libelle: 'Réunions et comptes rendus', icone: CalendarClock },
            { to: '/soutenances', libelle: 'Soutenances', icone: Presentation },
            { to: '/materiel', libelle: 'Matériel', icone: PackageSearch },
            { to: '/listes-achat', libelle: "Listes d'achat", icone: ShoppingCart },
            { to: '/exports', libelle: 'Rapports et exports', icone: FileBarChart },
          ],
        },
      ]
    case 'ENSEIGNANT': {
      const groupes: GroupeNavigation[] = [
        {
          liens: [
            tableauDeBord,
            { to: '/mes-sujets', libelle: 'Mes sujets', icone: NotebookPen },
            { to: '/sujets-departement', libelle: 'Sujets du département', icone: Library },
            { to: '/equipes-encadrees', libelle: 'Équipes encadrées', icone: GraduationCap },
            { to: '/reunions', libelle: 'Réunions et comptes rendus', icone: CalendarClock },
            { to: '/rapports', libelle: 'Rapports à lire', icone: FileSearch },
            { to: '/soutenances', libelle: 'Soutenances', icone: Presentation },
            { to: '/materiel-emprunte', libelle: 'Matériel emprunté', icone: PackageOpen },
            { to: '/projets-anterieurs', libelle: 'Projets antérieurs', icone: History },
            { to: '/exports', libelle: 'Rapports et exports', icone: FileBarChart },
          ],
        },
      ]
      if (utilisateur.chef_departement) {
        groupes.push({
          titre: `Département ${utilisateur.chef_departement.departement}`,
          liens: [
            { to: '/departement', libelle: 'Filières, classes et règles', icone: Building2 },
            { to: '/equipes-departement', libelle: 'Équipes du département', icone: UsersRound },
            { to: '/validation-sujets', libelle: 'Validation des sujets', icone: ClipboardCheck },
            { to: '/echeances', libelle: 'Échéances', icone: CalendarRange },
            { to: '/signalements', libelle: 'Signalements', icone: Flag },
            { to: '/depenses-departement', libelle: 'Dépenses du département', icone: Wallet },
            { to: '/demandes-entreprises', libelle: 'Demandes des entreprises', icone: Briefcase },
            { to: '/parrainages', libelle: 'Parrainages', icone: Handshake },
            { to: '/projets-anterieurs/gestion', libelle: 'Gérer les projets antérieurs', icone: Library },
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
            { to: '/signalements', libelle: 'Signalements', icone: Flag },
            { to: '/parrainages', libelle: 'Parrainages', icone: Handshake },
            { to: '/grilles-evaluation', libelle: "Grilles d'évaluation", icone: ClipboardList },
            { to: '/projets-anterieurs', libelle: 'Projets antérieurs', icone: History },
            { to: '/exports', libelle: 'Rapports et exports', icone: FileBarChart },
            { to: '/journal-audit', libelle: "Journal d'audit", icone: ScrollText },
          ],
        },
      ]
    case 'CSAF':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/listes-achat', libelle: "Listes d'achat à traiter", icone: ShoppingCart },
            { to: '/budgets', libelle: 'Budgets et dépenses', icone: PiggyBank },
            { to: '/rapports-approvisionnement', libelle: "Rapports d'approvisionnement", icone: Truck },
            { to: '/exports', libelle: 'Rapports et exports', icone: FileBarChart },
          ],
        },
      ]
    case 'RESPONSABLE_LABORATOIRE':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/inventaire', libelle: 'Inventaire', icone: Boxes },
            { to: '/approvisionnements', libelle: 'Approvisionnements', icone: Truck },
            { to: '/remises', libelle: 'Remises et restitutions', icone: PackageOpen },
            { to: '/exports', libelle: 'Rapports et exports', icone: FileBarChart },
          ],
        },
      ]
    case 'ENTREPRISE':
      return [
        {
          liens: [
            tableauDeBord,
            { to: '/propositions', libelle: 'Propositions de sujets', icone: HandCoins },
            { to: '/projets-disponibles', libelle: 'Projets à parrainer', icone: Handshake },
            { to: '/projets-suivis', libelle: 'Projets suivis', icone: FolderKanban },
            { to: '/documents-partages', libelle: 'Documents partagés', icone: FileStack },
            { to: '/exports', libelle: 'Rapports et exports', icone: FileBarChart },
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
