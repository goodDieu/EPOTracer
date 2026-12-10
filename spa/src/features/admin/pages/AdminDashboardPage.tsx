import { useQuery } from '@tanstack/react-query'
import { Activity, Building2, CalendarClock, FolderKanban, Inbox, ListChecks, MailWarning, UserCheck, Users, Wallet } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, Bandeau, Card, CardBody, CardHeader, EmptyState, StatCard, ChargementPage, ErreurRequete } from '@/components/ui'
import { formatDateHeure, formatFcfa } from '@/lib/format'
import { adminApi } from '../api'
import { IndicateursMateriel } from '../components/IndicateursMateriel'

/** Tableau de bord de l'administration, construit à partir des données réelles. */
export function AdminDashboardPage() {
  const tableau = useQuery({ queryKey: ['admin', 'tableau-de-bord'], queryFn: () => adminApi.tableauDeBord() })

  if (tableau.isPending) return <ChargementPage compact label="Chargement du tableau de bord…" />
  if (tableau.isError) return <ErreurRequete compact erreur={tableau.error} onRessayer={() => void tableau.refetch()} />
  const t = tableau.data
  const enAttente = t.comptes.par_statut.find((s) => s.code === 'EN_ATTENTE_ACTIVATION')?.total ?? 0
  const taux = t.liste_officielle.total ? Math.round((t.liste_officielle.inscrits / t.liste_officielle.total) * 100) : 0

  return (
    <div className="flex flex-col gap-6">
      <section className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          label="Comptes"
          valeur={t.comptes.total}
          detail={t.comptes.par_profil
            .filter((p) => p.total > 0)
            .map((p) => `${p.total} ${p.libelle.toLowerCase()}`)
            .join(' · ')}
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

      <IndicateursMateriel m={t.materiel} />

      <section aria-label="Projets de l'année" className="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <Card>
          <CardHeader title="Projets de l'année" description={`${t.projets.total} projet(s), par étape`} icon={<FolderKanban aria-hidden className="size-4 text-forest" />} />
          <CardBody>
            {t.projets.par_statut.length ? (
              <ul className="flex flex-col gap-2">
                {t.projets.par_statut.map((s) => (
                  <li key={s.code} className="flex flex-col gap-1 text-sm">
                    <span className="flex justify-between">
                      <span className="text-fg">{s.libelle}</span>
                      <strong>{s.total}</strong>
                    </span>
                    <span className="h-1.5 overflow-hidden rounded-full bg-surface-strong" aria-hidden>
                      <span className="block h-full rounded-full bg-forest" style={{ width: `${Math.round((s.total / Math.max(1, t.projets.total)) * 100)}%` }} />
                    </span>
                  </li>
                ))}
              </ul>
            ) : (
              <EmptyState icon={<FolderKanban aria-hidden className="size-6" />} title="Aucun projet cette année" />
            )}
          </CardBody>
        </Card>
        <StatCard
          label="Dépense réelle"
          valeur={formatFcfa(t.projets.depense_reelle)}
          detail={`Réemploi du matériel : ${t.projets.taux_reemploi === null ? 'non calculé' : `${String(t.projets.taux_reemploi).replace('.', ',')} %`}`}
          icone={<Wallet aria-hidden className="size-5" />}
          ton="warning"
          lien="/exports"
        />
        <StatCard
          label="Files en attente"
          valeur={t.projets.listes_en_attente + t.projets.parrainages_en_attente + t.projets.signalements_ouverts}
          detail={`${t.projets.listes_en_attente} liste(s) d'achat · ${t.projets.parrainages_en_attente} parrainage(s) · ${t.projets.signalements_ouverts} signalement(s)`}
          icone={<Inbox aria-hidden className="size-5" />}
          ton="info"
          lien="/parrainages"
        />
      </section>

      {t.comptes.invitations_expirees > 0 ? (
        <Bandeau ton="danger" to="/utilisateurs" icone={<MailWarning aria-hidden className="size-5 shrink-0" />}>
          {t.comptes.invitations_expirees} invitation{t.comptes.invitations_expirees > 1 ? 's ont' : ' a'} expiré sans connexion. Renvoyez-les depuis « Utilisateurs ».
        </Bandeau>
      ) : null}

      <section className="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <Card>
          <CardHeader title="En attente d'activation" icon={<UserCheck aria-hidden className="size-4 text-warning" />} />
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
            icon={<Activity aria-hidden className="size-4 text-forest" />}
            action={
              <Link to="/journal-audit" className="text-sm font-medium text-forest hover:underline">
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
        <CardHeader title="Prochaines échéances" icon={<CalendarClock aria-hidden className="size-4 text-forest" />} />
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
