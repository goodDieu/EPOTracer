import {
  Activity,
  Boxes,
  Briefcase,
  CalendarCheck,
  CalendarClock,
  ClipboardList,
  FileSpreadsheet,
  FolderKanban,
  PackageOpen,
  Recycle,
  ScrollText,
  ShoppingCart,
  UserCheck,
  Users,
  Wallet,
  type LucideIcon,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Badge, Card, CardBody, CardHeader, EmptyState, Spinner } from '@/components/ui'
import { lazy, Suspense } from 'react'
import { useUtilisateur } from '@/features/auth/hooks'
import type { TypeProfil } from '@/features/auth/types'

type CleCarte = keyof typeof import('../locales/fr.json')['cartes']

interface Indicateur {
  cle: CleCarte
  icone: LucideIcon
}

/** Indicateurs prévus pour chaque profil (alimentés dans les prochaines phases). */
const AdminDashboardPage = lazy(async () => ({ default: (await import('@/features/admin/pages/AdminDashboardPage')).AdminDashboardPage }))

const indicateurs: Record<TypeProfil, Indicateur[]> = {
  ETUDIANT: [
    { cle: 'etatProjets', icone: FolderKanban },
    { cle: 'tauxReemploi', icone: Recycle },
    { cle: 'depenseReelle', icone: Wallet },
    { cle: 'rencontres', icone: CalendarCheck },
  ],
  ENSEIGNANT: [
    { cle: 'etatProjets', icone: FolderKanban },
    { cle: 'tauxReemploi', icone: Recycle },
    { cle: 'rencontres', icone: CalendarCheck },
  ],
  ADMINISTRATEUR: [
    { cle: 'comptes', icone: Users },
    { cle: 'comptesEnAttente', icone: UserCheck },
    { cle: 'listeEtudiants', icone: FileSpreadsheet },
    { cle: 'journalAudit', icone: ScrollText },
  ],
  CSAF: [
    { cle: 'listesAchat', icone: ShoppingCart },
    { cle: 'budget', icone: Wallet },
  ],
  RESPONSABLE_LABORATOIRE: [
    { cle: 'inventaire', icone: Boxes },
    { cle: 'pretsEnCours', icone: PackageOpen },
  ],
  ENTREPRISE: [
    { cle: 'propositions', icone: Briefcase },
    { cle: 'projetsSuivis', icone: ClipboardList },
  ],
}

export function DashboardPage() {
  const { t, i18n } = useTranslation('dashboard')
  const utilisateur = useUtilisateur()
  const cartes = utilisateur.chef_departement
    ? [...indicateurs.ENSEIGNANT, { cle: 'depenseReelle' as const, icone: Wallet }]
    : indicateurs[utilisateur.type_profil.code]
  const estAdmin = utilisateur.type_profil.code === 'ADMINISTRATEUR'
  const derniere = utilisateur.derniere_connexion
    ? new Intl.DateTimeFormat(i18n.language, { dateStyle: 'long', timeStyle: 'short' }).format(new Date(utilisateur.derniere_connexion))
    : null

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-4 px-0.5 sm:flex-row sm:items-end sm:justify-between">
        <div className="flex flex-col gap-1">
          <p className="text-xs font-extrabold tracking-[0.08em] text-fg-subtle uppercase">Tableau de bord</p>
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="text-[clamp(1.65rem,2vw,2.25rem)] leading-tight font-extrabold tracking-[-0.05em] text-fg">{t('bonjour', { prenom: utilisateur.prenom })}</h1>
            <Badge tone="primary">{utilisateur.chef_departement ? `Chef du département ${utilisateur.chef_departement.departement}` : utilisateur.type_profil.libelle}</Badge>
          </div>
          <p className="text-[0.9rem] text-fg-muted">{t('intro')}</p>
          {derniere ? <p className="text-xs text-fg-subtle">{t('derniereConnexion', { date: derniere })}</p> : null}
        </div>
        <span className="inline-flex w-fit items-center rounded-full border border-border bg-surface px-3 py-2 text-[0.8rem] font-bold text-fg-muted first-letter:uppercase">
          {new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date())}
        </span>
      </div>

      {estAdmin ? (
        <Suspense fallback={<Spinner label="Chargement du tableau de bord…" />}>
          <AdminDashboardPage />
        </Suspense>
      ) : null}

      <section className={estAdmin ? 'hidden' : 'grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4'}>
        {cartes.map(({ cle, icone: Icone }) => (
          <Card key={cle} className="flex items-start gap-4 p-5">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-forest-soft text-forest">
              <Icone aria-hidden className="size-5" />
            </span>
            <div className="flex min-w-0 flex-col gap-1">
              <h2 className="text-sm font-medium text-fg-muted">{t(`cartes.${cle}`)}</h2>
              <p className="text-2xl font-semibold text-fg">—</p>
              <p className="text-xs text-fg-muted">{t('bientot')}</p>
            </div>
          </Card>
        ))}
      </section>

      {utilisateur.type_profil.code === 'ETUDIANT' || utilisateur.type_profil.code === 'ENSEIGNANT' ? (
        <section className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <Card>
            <CardHeader title={t('cartes.activiteRecente')} icon={<Activity aria-hidden className="size-4 text-forest" />} />
            <CardBody>
              <EmptyState icon={<Activity aria-hidden className="size-6" />} title={t('vide.activite')} />
            </CardBody>
          </Card>
          <Card>
            <CardHeader title={t('cartes.prochainesEcheances')} icon={<CalendarClock aria-hidden className="size-4 text-forest" />} />
            <CardBody>
              <EmptyState icon={<CalendarClock aria-hidden className="size-6" />} title={t('vide.echeances')} />
            </CardBody>
          </Card>
        </section>
      ) : null}
    </div>
  )
}
