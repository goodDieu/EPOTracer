import {
  BookOpenText,
  Boxes,
  Briefcase,
  Building2,
  CalendarClock,
  FileSpreadsheet,
  FolderKanban,
  GraduationCap,
  History,
  LayoutDashboard,
  Library,
  Lightbulb,
  NotebookPen,
  PackageOpen,
  ScrollText,
  Settings,
  ShoppingCart,
  UserCog,
  UsersRound,
  Wallet,
  type LucideIcon,
} from 'lucide-react'
import type { TypeProfil } from '@/features/auth/types'

export interface LienNavigation {
  to: string
  cle: string
  icone: LucideIcon
}

const tableauDeBord: LienNavigation = { to: '/', cle: 'navigation.tableauDeBord', icone: LayoutDashboard }

/** Menu latéral propre à chaque profil. */
export const navigationParProfil: Record<TypeProfil, LienNavigation[]> = {
  ETUDIANT: [
    tableauDeBord,
    { to: '/equipes', cle: 'navigation.monEquipe', icone: UsersRound },
    { to: '/sujets', cle: 'navigation.sujets', icone: BookOpenText },
    { to: '/projets-anterieurs', cle: 'navigation.projetsAnterieurs', icone: History },
    { to: '/idees', cle: 'navigation.mesIdees', icone: Lightbulb },
    { to: '/reunions', cle: 'navigation.reunions', icone: CalendarClock },
  ],
  ENSEIGNANT: [
    tableauDeBord,
    { to: '/mes-sujets', cle: 'navigation.mesSujets', icone: NotebookPen },
    { to: '/sujets-departement', cle: 'navigation.sujetsDepartement', icone: Library },
    { to: '/equipes-encadrees', cle: 'navigation.equipesEncadrees', icone: GraduationCap },
    { to: '/reunions', cle: 'navigation.reunions', icone: CalendarClock },
  ],
  ADMINISTRATEUR: [
    tableauDeBord,
    { to: '/utilisateurs', cle: 'navigation.utilisateurs', icone: UserCog },
    { to: '/etablissement', cle: 'navigation.etablissement', icone: Building2 },
    { to: '/liste-etudiants', cle: 'navigation.listeEtudiants', icone: FileSpreadsheet },
    { to: '/journal-audit', cle: 'navigation.journalAudit', icone: ScrollText },
    { to: '/parametres', cle: 'navigation.parametres', icone: Settings },
  ],
  CSAF: [
    tableauDeBord,
    { to: '/listes-achat', cle: 'navigation.listesAchat', icone: ShoppingCart },
    { to: '/depenses', cle: 'navigation.depenses', icone: Wallet },
  ],
  RESPONSABLE_LABORATOIRE: [
    tableauDeBord,
    { to: '/inventaire', cle: 'navigation.inventaire', icone: Boxes },
    { to: '/prets', cle: 'navigation.prets', icone: PackageOpen },
  ],
  ENTREPRISE: [
    tableauDeBord,
    { to: '/propositions', cle: 'navigation.propositions', icone: Briefcase },
    { to: '/projets-suivis', cle: 'navigation.projetsSuivis', icone: FolderKanban },
  ],
}
