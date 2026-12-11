import { lazy, Suspense, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import {
  Activity,
  Award,
  FileStack,
  CalendarRange,
  Boxes,
  Briefcase,
  CalendarCheck,
  CalendarClock,
  ClipboardList,
  FolderKanban,
  GraduationCap,
  PackageOpen,
  Presentation,
  PiggyBank,
  Recycle,
  ShoppingCart,
  Truck,
  TriangleAlert,
  UsersRound,
  Wallet,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Badge, Bandeau, Card, CardBody, CardHeader, EmptyState, Spinner, StatCard, ChargementPage, ErreurRequete } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import type { TypeProfil, Utilisateur } from '@/features/auth/types'
import { equipesApi } from '@/features/equipes/api'
import type { TableauDeBordPersonnel } from '@/features/equipes/types'
import { formatDate, formatDateHeure, formatFcfa, NON_RENSEIGNE } from '@/lib/format'

const AdminDashboardPage = lazy(async () => ({ default: (await import('@/features/admin/pages/AdminDashboardPage')).AdminDashboardPage }))

interface Carte {
  label: string
  valeur: ReactNode
  detail: string
  icone: ReactNode
  lien?: string
  ton?: 'primary' | 'warning' | 'info' | 'danger' | 'violet'
}

/** Cartes propres à chaque acteur ; les valeurs des phases suivantes restent à zéro tant qu'elles n'existent pas. */
function cartesPour(utilisateur: Utilisateur, donnees: TableauDeBordPersonnel | undefined): Carte[] {
  const taux = donnees?.taux_reemploi
  const reemploi = (detail: string): Carte => ({
    label: 'Taux de réemploi',
    valeur: taux === null || taux === undefined ? NON_RENSEIGNE : `${String(taux).replace('.', ',')} %`,
    detail,
    icone: <Recycle aria-hidden className="size-5" />,
    ton: 'info',
  })
  const depense = (detail: string, lien?: string): Carte => ({
    label: 'Dépense réelle',
    valeur: formatFcfa(donnees?.depense_reelle),
    detail,
    icone: <Wallet aria-hidden className="size-5" />,
    ton: 'warning',
    ...(lien ? { lien } : {}),
  })
  const economies: Carte = {
    label: 'Économies grâce au réemploi',
    valeur: formatFcfa(donnees?.economies_reemploi),
    detail: 'Achats évités en réutilisant le matériel',
    icone: <Recycle aria-hidden className="size-5" />,
    ton: 'primary',
  }
  const metier = donnees?.cartes_metier ?? {}
  const compte = (n: number | undefined) => (n === undefined ? NON_RENSEIGNE : String(n))
  const r = donnees?.rencontres
  const rencontres: Carte = {
    label: 'Rencontres',
    valeur: r ? `${r.a_venir} à venir` : NON_RENSEIGNE,
    detail: r ? `${r.passees} tenue${r.passees > 1 ? 's' : ''}${r.prochaine ? ` · prochaine le ${formatDateHeure(r.prochaine)}` : ''}` : 'Réunions et comptes rendus',
    icone: <CalendarCheck aria-hidden className="size-5" />,
    lien: '/reunions',
    ton: 'violet',
  }

  switch (utilisateur.type_profil.code) {
    case 'ETUDIANT': {
      const etat = donnees?.etat_projets
      const equipe = etat?.equipe
      const projet = etat?.projet
      return [
        projet
          ? {
              label: 'État des projets',
              valeur: `${projet.avancement} %`,
              detail: `${projet.titre} · ${projet.statut}`,
              icone: <FolderKanban aria-hidden className="size-5" />,
              lien: `/projets/${projet.id}`,
              ton: 'primary',
            }
          : {
              label: 'État des projets',
              valeur: equipe ? equipe.nom : etat?.statut === 'INVITATION' ? 'Invitation reçue' : 'Sans équipe',
              detail: equipe
                ? `${equipe.membres} membre${equipe.membres > 1 ? 's' : ''} · ${equipe.type_projet} · sujet à choisir`
                : etat?.invitations_en_attente
                  ? `${etat.invitations_en_attente} invitation${etat.invitations_en_attente > 1 ? 's' : ''} à traiter`
                  : 'Créez votre équipe ou attendez une invitation',
              icone: <UsersRound aria-hidden className="size-5" />,
              lien: '/equipes',
              ton: equipe ? 'primary' : 'warning',
            },
        reemploi('Composants remis qui avaient déjà servi'),
        depense('Achats reçus et achats personnels du projet', '/listes-achat'),
        rencontres,
      ]
    }
    case 'ENSEIGNANT': {
      const cartes: Carte[] = [
        { label: 'État des projets', valeur: 'Équipes encadrées', detail: 'Avancement de chaque projet', icone: <FolderKanban aria-hidden className="size-5" />, lien: '/equipes-encadrees' },
        reemploi(utilisateur.chef_departement ? 'Projets du département' : 'Projets encadrés'),
        rencontres,
      ]
      if (utilisateur.chef_departement) cartes.splice(2, 0, depense('Toutes les dépenses du département', '/depenses-departement'))
      return cartes
    }
    case 'CSAF':
      return [
        {
          label: "Listes d'achat à traiter",
          valeur: compte(metier.listes_a_traiter),
          detail: `${compte(metier.listes_a_transmettre)} à transmettre au laboratoire`,
          icone: <ShoppingCart aria-hidden className="size-5" />,
          lien: '/listes-achat',
        },
        {
          label: 'Budgets alloués',
          valeur: formatFcfa(metier.budget_alloue),
          detail: 'Année ouverte, toutes équipes',
          icone: <PiggyBank aria-hidden className="size-5" />,
          lien: '/budgets',
          ton: 'info',
        },
        depense('Réceptions au prix réel (année ouverte)', '/rapports-approvisionnement'),
        economies,
      ]
    case 'RESPONSABLE_LABORATOIRE':
      return [
        {
          label: 'Matériel en stock',
          valeur: compte(metier.composants_disponibles),
          detail: `Composants disponibles sur ${compte(metier.composants_suivis)} suivis`,
          icone: <Boxes aria-hidden className="size-5" />,
          lien: '/inventaire',
        },
        { label: 'Prêts en cours', valeur: compte(metier.materiel_remis), detail: 'Composants chez les équipes', icone: <PackageOpen aria-hidden className="size-5" />, ton: 'info', lien: '/remises' },
        {
          label: 'Approvisionnements',
          valeur: compte(metier.approvisionnements_en_cours),
          detail: 'Listes transmises en cours',
          icone: <Truck aria-hidden className="size-5" />,
          ton: 'violet',
          lien: '/approvisionnements',
        },
        {
          label: 'Défauts à traiter',
          valeur: compte(metier.defauts_ouverts),
          detail: 'Signalés par les équipes',
          icone: <TriangleAlert aria-hidden className="size-5" />,
          ton: 'warning',
          lien: '/inventaire?onglet=defauts',
        },
        reemploi('Composants réemployés du laboratoire'),
        economies,
      ]
    case 'ENTREPRISE':
      return [
        { label: 'Sujets proposés', valeur: compte(metier.sujets_proposes), detail: 'Propositions de votre entreprise', icone: <Briefcase aria-hidden className="size-5" />, lien: '/propositions' },
        {
          label: 'Projets suivis',
          valeur: compte(metier.projets_parraines),
          detail: `${compte(metier.demandes_en_attente)} demande(s) de parrainage en attente`,
          icone: <ClipboardList aria-hidden className="size-5" />,
          ton: 'info',
          lien: '/projets-suivis',
        },
        {
          label: 'Livrables partagés',
          valeur: compte(metier.livrables_partages),
          detail: 'Ouverts par les départements',
          icone: <FileStack aria-hidden className="size-5" />,
          ton: 'violet',
          lien: '/documents-partages',
        },
        {
          label: 'Évaluations à faire',
          valeur: compte(metier.evaluations_a_faire),
          detail: 'Projets soutenus à évaluer',
          icone: <Award aria-hidden className="size-5" />,
          ton: 'warning',
          lien: '/projets-suivis',
        },
      ]
    case 'ADMINISTRATEUR':
      return []
  }
}

const ICONES_ECHEANCE = { echeance: CalendarRange, rencontre: CalendarCheck, soutenance: Presentation } as const

const AVEC_ACTIVITE: TypeProfil[] = ['ETUDIANT', 'ENSEIGNANT', 'CSAF', 'RESPONSABLE_LABORATOIRE', 'ENTREPRISE']

export function DashboardPage() {
  const { t } = useTranslation('dashboard')
  const utilisateur = useUtilisateur()
  const estAdmin = utilisateur.type_profil.code === 'ADMINISTRATEUR'
  const personnel = useQuery({ queryKey: ['tableau-de-bord', 'personnel'], queryFn: () => equipesApi.tableauDeBord(), enabled: !estAdmin })
  const cartes = cartesPour(utilisateur, personnel.data)
  const derniere = utilisateur.derniere_connexion ? formatDateHeure(utilisateur.derniere_connexion) : null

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
          {derniere ? <p className="text-xs text-fg-subtle">Dernière connexion : {derniere}</p> : null}
        </div>
        <span className="inline-flex w-fit items-center rounded-full border border-border bg-surface px-3 py-2 text-[0.8rem] font-bold text-fg-muted first-letter:uppercase">
          {new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date())}
        </span>
      </div>

      {utilisateur.rattachement && !utilisateur.rattachement.complet ? (
        <Bandeau ton="warning" to="/profil" icone={<GraduationCap aria-hidden className="size-5" />}>
          Complétez votre rattachement (département, filière puis classe) dans votre profil : il est nécessaire pour créer ou rejoindre une équipe.
        </Bandeau>
      ) : null}

      {estAdmin ? (
        <Suspense fallback={<Spinner label="Chargement du tableau de bord…" />}>
          <AdminDashboardPage />
        </Suspense>
      ) : (
        <>
          <section aria-label="Indicateurs" className="grid grid-cols-1 gap-[13px] sm:grid-cols-2 xl:grid-cols-4">
            {cartes.map((c) => (
              <StatCard key={c.label} label={c.label} valeur={c.valeur} detail={c.detail} icone={c.icone} {...(c.lien ? { lien: c.lien } : {})} {...(c.ton ? { ton: c.ton } : {})} />
            ))}
          </section>

          {AVEC_ACTIVITE.includes(utilisateur.type_profil.code) ? (
            <section className="grid grid-cols-1 gap-4 lg:grid-cols-2">
              <Card>
                <CardHeader title={t('cartes.activiteRecente')} description="Vos dernières actions et celles qui vous concernent." icon={<Activity aria-hidden className="size-4 text-forest" />} />
                <CardBody>
                  {personnel.isPending ? (
                    <ChargementPage compact label="Chargement…" />
                  ) : personnel.isError ? (
                    <ErreurRequete compact erreur={personnel.error} onRessayer={() => void personnel.refetch()} />
                  ) : personnel.data.activite_recente.length ? (
                    <ol className="flex flex-col divide-y divide-border">
                      {personnel.data.activite_recente.map((a) => (
                        <li key={a.id} className="flex flex-col gap-0.5 py-2.5 text-[0.86rem] sm:flex-row sm:justify-between sm:gap-4">
                          <span className="text-fg">{a.phrase}</span>
                          <time dateTime={a.date} className="shrink-0 text-xs text-fg-subtle">
                            {formatDateHeure(a.date)}
                          </time>
                        </li>
                      ))}
                    </ol>
                  ) : (
                    <EmptyState icon={<Activity aria-hidden className="size-6" />} title={t('vide.activite')} />
                  )}
                </CardBody>
              </Card>
              <Card>
                <CardHeader title={t('cartes.prochainesEcheances')} description="Dépôts, réunions et soutenances à venir." icon={<CalendarClock aria-hidden className="size-4 text-forest" />} />
                <CardBody>
                  {personnel.isPending ? (
                    <ChargementPage compact label="Chargement…" />
                  ) : personnel.isError ? (
                    <ErreurRequete compact erreur={personnel.error} onRessayer={() => void personnel.refetch()} />
                  ) : personnel.data.prochaines_echeances.length ? (
                    <ol className="flex flex-col divide-y divide-border">
                      {personnel.data.prochaines_echeances.map((e) => {
                        const Icone = ICONES_ECHEANCE[e.type]
                        const contenu = (
                          <>
                            <span className="flex items-center gap-2 text-fg">
                              <Icone aria-hidden className="size-4 shrink-0 text-forest" />
                              {e.libelle}
                            </span>
                            <time dateTime={e.date} className="shrink-0 text-xs text-fg-subtle">
                              {e.type === 'echeance' ? formatDate(e.date) : formatDateHeure(e.date)}
                            </time>
                          </>
                        )
                        return (
                          <li key={`${e.type}-${e.date}-${e.libelle}`} className="py-2.5 text-[0.86rem]">
                            {e.lien ? (
                              <Link to={e.lien} className="flex flex-col gap-0.5 hover:text-forest sm:flex-row sm:justify-between sm:gap-4">
                                {contenu}
                              </Link>
                            ) : (
                              <div className="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-4">{contenu}</div>
                            )}
                          </li>
                        )
                      })}
                    </ol>
                  ) : (
                    <EmptyState icon={<CalendarClock aria-hidden className="size-6" />} title={t('vide.echeances')} description="Échéances du département, rencontres et soutenances à venir." />
                  )}
                </CardBody>
              </Card>
            </section>
          ) : null}
        </>
      )}
    </div>
  )
}
