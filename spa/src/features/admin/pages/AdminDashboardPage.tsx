import { useQuery } from '@tanstack/react-query'
import { Activity, Building2, CalendarClock, ListChecks, MailWarning, UserCheck, Users } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Card, CardBody, CardHeader, EmptyState, Spinner, StatCard } from '@/components/ui'
import { formatDateHeure } from '@/lib/format'
import { adminApi } from '../api'

/** Tableau de bord de l'administration, construit à partir des données réelles. */
export function AdminDashboardPage() {
  const tableau = useQuery({ queryKey: ['admin', 'tableau-de-bord'], queryFn: () => adminApi.tableauDeBord() })

  if (tableau.isPending) return <Spinner label="Chargement du tableau de bord…" />
  if (!tableau.data) return null
  const t = tableau.data
  const enAttente = t.comptes.par_statut.find((s) => s.code === 'EN_ATTENTE_ACTIVATION')?.total ?? 0
  const taux = t.liste_officielle.total ? Math.round((t.liste_officielle.inscrits / t.liste_officielle.total) * 100) : 0

  return (
    <div className="flex flex-col gap-6">
      <section className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          label="Comptes"
          valeur={t.comptes.total}
          detail={t.comptes.par_profil.filter((p) => p.total > 0).map((p) => `${p.total} ${p.libelle.toLowerCase()}`).join(' · ')}
          icone={<Users aria-hidden className="size-5" />}
          lien="/utilisateurs"
        />
        <StatCard
          label="Inscriptions à activer"
          valeur={enAttente}
          detail={enAttente ? 'Inscriptions hors liste officielle à vérifier' : 'Rien à traiter'}
          icone={<UserCheck aria-hidden className="size-5" />}
          ton={enAttente ? 'warning' : 'primary'}
          lien="/utilisateurs?statut=EN_ATTENTE_ACTIVATION"
        />
        <StatCard
          label="Liste officielle"
          valeur={`${t.liste_officielle.inscrits} / ${t.liste_officielle.total}`}
          detail={t.liste_officielle.total ? `${taux} % des étudiants inscrits` : 'Importez la liste de la scolarité'}
          icone={<ListChecks aria-hidden className="size-5" />}
          ton="info"
          lien="/liste-officielle"
        />
        <StatCard
          label="Départements"
          valeur={t.organisation.departements}
          detail={t.organisation.departements_sans_chef ? `${t.organisation.departements_sans_chef} sans chef désigné` : `Année ${t.organisation.annee_ouverte ?? 'non ouverte'}`}
          icone={<Building2 aria-hidden className="size-5" />}
          ton={t.organisation.departements_sans_chef ? 'warning' : 'primary'}
          lien="/organisation"
        />
      </section>

      {t.comptes.invitations_expirees > 0 ? (
        <Link
          to="/utilisateurs"
          className="flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200"
        >
          <MailWarning aria-hidden className="size-5 shrink-0" />
          {t.comptes.invitations_expirees} invitation{t.comptes.invitations_expirees > 1 ? 's ont' : ' a'} expiré sans connexion. Renvoyez-les depuis « Utilisateurs ».
        </Link>
      ) : null}

      <section className="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <Card>
          <CardHeader title="En attente d'activation" icon={<UserCheck aria-hidden className="size-4 text-amber-600" />} />
          <CardBody className="p-0">
            {t.en_attente.length === 0 ? (
              <EmptyState icon={<UserCheck aria-hidden className="size-6" />} title="Aucun compte en attente" />
            ) : (
              <ul className="divide-y divide-border">
                {t.en_attente.map((c) => (
                  <li key={c.id} className="flex items-center justify-between gap-2 px-5 py-3 text-sm">
                    <span>
                      {c.profil} · <strong className="font-medium">{c.nom_complet}</strong>
                    </span>
                    <Badge tone="warning">{formatDateHeure(c.depuis).split(' à ')[0]}</Badge>
                  </li>
                ))}
              </ul>
            )}
          </CardBody>
        </Card>

        <Card className="lg:col-span-2">
          <CardHeader
            title="Activité récente"
            icon={<Activity aria-hidden className="size-4 text-primary-600" />}
            action={
              <Link to="/journal-audit" className="text-sm font-medium text-primary-700 hover:underline dark:text-primary-200">
                Tout le journal
              </Link>
            }
          />
          <CardBody className="p-0">
            <ol className="divide-y divide-border">
              {t.activite_recente.map((a) => (
                <li key={a.id} className="flex flex-col gap-0.5 px-5 py-3 text-sm sm:flex-row sm:justify-between sm:gap-4">
                  <span className="text-fg">{a.phrase}</span>
                  <time className="shrink-0 text-xs text-fg-muted" dateTime={a.date}>
                    {formatDateHeure(a.date)}
                  </time>
                </li>
              ))}
            </ol>
          </CardBody>
        </Card>
      </section>

      <Card>
        <CardHeader title="Prochaines échéances" icon={<CalendarClock aria-hidden className="size-4 text-primary-600" />} />
        <CardBody>
          <EmptyState
            icon={<CalendarClock aria-hidden className="size-6" />}
            title="Aucune échéance planifiée"
            description="Les échéances des départements (dépôt des sujets, soutenances…) apparaîtront ici."
          />
        </CardBody>
      </Card>
    </div>
  )
}
