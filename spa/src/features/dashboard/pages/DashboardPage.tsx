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
    <div className="mx-auto flex max-w-6xl flex-col gap-6">
      <div className="flex flex-col gap-1">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-2xl font-semibold text-fg">{t('bonjour', { prenom: utilisateur.prenom })}</h1>
          <Badge tone="primary">{utilisateur.type_profil.libelle}</Badge>
        </div>
        <p className="text-sm text-fg-muted">{t('intro')}</p>
        {derniere ? <p className="text-xs text-fg-muted">{t('derniereConnexion', { date: derniere })}</p> : null}
      </div>

      {estAdmin ? (
        <Suspense fallback={<Spinner label="Chargement du tableau de bord…" />}>
          <AdminDashboardPage />
        </Suspense>
      ) : null}

      <section className={estAdmin ? 'hidden' : 'grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4'}>
        {cartes.map(({ cle, icone: Icone }) => (
          <Card key={cle} className="flex items-start gap-4 p-5">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-800/30 dark:text-primary-200">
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
            <CardHeader title={t('cartes.activiteRecente')} icon={<Activity aria-hidden className="size-4 text-primary-600" />} />
            <CardBody>
              <EmptyState icon={<Activity aria-hidden className="size-6" />} title={t('vide.activite')} />
            </CardBody>
          </Card>
          <Card>
            <CardHeader title={t('cartes.prochainesEcheances')} icon={<CalendarClock aria-hidden className="size-4 text-primary-600" />} />
            <CardBody>
              <EmptyState icon={<CalendarClock aria-hidden className="size-6" />} title={t('vide.echeances')} />
            </CardBody>
          </Card>
        </section>
      ) : null}
    </div>
  )
}
