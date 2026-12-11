import { useState } from 'react'
import { useNomFilAriane } from '@/components/layout/useNomFilAriane'
import { useQuery } from '@tanstack/react-query'
import { BookOpenText, Boxes, CalendarClock, ClipboardList, FileStack, FolderKanban, GraduationCap, History, Presentation, ShoppingCart, UsersRound } from 'lucide-react'
import { Link, useParams, useSearchParams } from 'react-router'
import { EvaluationsProjet } from '@/features/entreprises/components/Evaluations'
import { AchatsProjet } from '@/features/achats/components/AchatsProjet'
import { MaterielProjet } from '@/features/laboratoire/components/MaterielProjet'
import { Badge, Button, Card, CardBody, CardHeader, EmptyState, PageHeader, Tabs, ChargementPage, ErreurRequete } from '@/components/ui'
import { useUtilisateur } from '@/features/auth/hooks'
import { formatDateHeure } from '@/lib/format'
import { projetApi, rencontresApi, soutenancesApi } from '../api'
import { DocumentsProjet } from '../components/DocumentsProjet'
import { PassationProjet } from '../components/PassationProjet'
import { RencontreCarte } from '../components/RencontreCarte'
import { PlanifierSoutenanceModal, SoutenanceCarte } from '../components/Soutenances'
import { ComplementsProjet } from '@/features/anterieurs/components/ComplementsProjet'

type Onglet = 'documents' | 'materiel' | 'achats' | 'rencontres' | 'passation' | 'soutenance' | 'historique'

/** Espace d'un projet : livrables, rencontres, fiche de passation, soutenance et historique. */
export default function ProjetPage() {
  const { id = '' } = useParams()
  const [params] = useSearchParams()
  const estEntreprise = useUtilisateur().type_profil.code === 'ENTREPRISE'
  const [onglet, setOnglet] = useState<Onglet>((params.get('onglet') as Onglet | null) ?? 'documents')
  const [planifier, setPlanifier] = useState(false)
  const projet = useQuery({
    queryKey: ['projet', id],
    queryFn: () => projetApi.lire(id),
  })
  useNomFilAriane(projet.data?.titre)
  const rencontres = useQuery({
    queryKey: ['rencontres', 'projet', id],
    queryFn: () => rencontresApi.lister({ projet_id: id, par_page: 100 }),
    enabled: onglet === 'rencontres',
  })
  const soutenances = useQuery({
    queryKey: ['soutenances', 'projet', id],
    queryFn: () => soutenancesApi.lister({ projet_id: id, par_page: 100 }),
    enabled: onglet === 'soutenance',
  })

  if (projet.isPending) return <ChargementPage label="Chargement du projet…" />
  if (projet.isError) return <ErreurRequete erreur={projet.error} onRessayer={() => void projet.refetch()} />
  const p = projet.data
  const soutenancesProjet = (soutenances.data?.data ?? []).filter((s) => s.projet.id === p.id)
  const rencontresProjet = (rencontres.data?.data ?? []).filter((r) => r.projet.id === p.id)

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow={`Projet ${p.type_projet.code} · ${p.annee}`}
        title={p.titre}
        description={`Équipe ${p.equipe.nom}${p.equipe.classe ? ` (${p.equipe.classe})` : ''} · ${p.departement.nom}`}
        icon={<FolderKanban aria-hidden className="size-5" />}
        actions={
          <Link
            to={`/sujets/${p.sujet.id}`}
            className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-3.5 text-[0.9rem] font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
          >
            <BookOpenText aria-hidden className="size-4" />
            Fiche du sujet
          </Link>
        }
      />

      <section className="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <Card>
          <CardBody>
            <div className="flex flex-col gap-2">
              <div className="flex items-center justify-between text-sm">
                <span className="font-extrabold text-fg">{p.statut.libelle}</span>
                <span className="text-fg-subtle">{p.statut.avancement} %</span>
              </div>
              <div className="h-2 overflow-hidden rounded-full bg-surface-strong" role="progressbar" aria-valuenow={p.statut.avancement} aria-valuemin={0} aria-valuemax={100} aria-label="Avancement">
                <div className="h-full rounded-full bg-forest" style={{ width: `${p.statut.avancement}%` }} />
              </div>
              {p.publie_base_connaissances ? <Badge tone="success">Publié dans la base de connaissances</Badge> : null}
            </div>
          </CardBody>
        </Card>
        <Card>
          <CardBody>
            <p className="mb-1 flex items-center gap-1.5 text-[0.8rem] font-bold text-info">
              <UsersRound aria-hidden className="size-4" />
              Équipe
            </p>
            <p className="text-sm text-fg">{p.equipe.membres.map((m) => (m.role ? `${m.nom_complet} (${m.role})` : m.nom_complet)).join(', ')}</p>
          </CardBody>
        </Card>
        <Card>
          <CardBody>
            <p className="mb-1 flex items-center gap-1.5 text-[0.8rem] font-bold text-info">
              <GraduationCap aria-hidden className="size-4" />
              Encadrement
            </p>
            <p className="text-sm text-fg">{p.encadrants.length ? p.encadrants.map((e) => `${e.nom_complet} (${e.role})`).join(', ') : 'À désigner'}</p>
          </CardBody>
        </Card>
      </section>

      <Tabs<Onglet>
        label="Rubriques du projet"
        actif={onglet}
        onChange={setOnglet}
        onglets={[
          {
            cle: 'documents',
            libelle: 'Documents',
            icone: <FileStack aria-hidden className="size-4" />,
          },
          { cle: 'materiel', libelle: 'Matériel', icone: <Boxes aria-hidden className="size-4" /> },
          { cle: 'achats', libelle: 'Achats', icone: <ShoppingCart aria-hidden className="size-4" /> },
          {
            cle: 'rencontres',
            libelle: 'Rencontres',
            icone: <CalendarClock aria-hidden className="size-4" />,
          },
          {
            cle: 'passation',
            libelle: 'Passation',
            icone: <ClipboardList aria-hidden className="size-4" />,
          },
          {
            cle: 'soutenance',
            libelle: 'Soutenance',
            icone: <Presentation aria-hidden className="size-4" />,
          },
          {
            cle: 'historique',
            libelle: 'Historique',
            icone: <History aria-hidden className="size-4" />,
          },
        ]}
      />

      <div role="tabpanel" aria-labelledby={`onglet-${onglet}`}>
        {onglet === 'documents' ? (
          <Card>
            <CardHeader
              title="Livrables"
              description="Documents déposés par l'équipe ; les encadrants donnent leur avis sur les rapports."
              icon={<FileStack aria-hidden className="size-4 text-forest" />}
            />
            <CardBody>
              <DocumentsProjet
                projetId={p.id}
                peutDeposer={p.permissions.contribuer || (estEntreprise && !['CLOTURE'].includes(p.statut.code))}
                peutAviser={p.permissions.encadrer}
                peutPartager={p.permissions.diriger && p.entreprise !== null}
                entreprise={estEntreprise}
              />
            </CardBody>
          </Card>
        ) : null}
        {onglet === 'materiel' ? <MaterielProjet projet={p} /> : null}
        {onglet === 'achats' ? <AchatsProjet projet={p} /> : null}
        {onglet === 'rencontres' ? (
          rencontres.isPending ? (
            <ChargementPage label="Chargement…" />
          ) : rencontres.isError ? (
            <ErreurRequete erreur={rencontres.error} onRessayer={() => void rencontres.refetch()} />
          ) : rencontresProjet.length ? (
            <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
              {rencontresProjet.map((r) => (
                <RencontreCarte key={r.id} rencontre={r} vueEnseignant={p.permissions.encadrer} />
              ))}
            </div>
          ) : (
            <Card>
              <EmptyState
                icon={<CalendarClock aria-hidden className="size-6" />}
                title="Aucune rencontre pour ce projet"
                description="Les rencontres se planifient depuis « Réunions et comptes rendus »."
              />
            </Card>
          )
        ) : null}
        {onglet === 'passation' ? (
          <Card>
            <CardHeader title="Fiche de passation" description="Bilan du prototype pour les équipes qui reprendront le projet." icon={<ClipboardList aria-hidden className="size-4 text-forest" />} />
            <CardBody>
              <PassationProjet projet={p} />
            </CardBody>
          </Card>
        ) : null}
        {onglet === 'passation' && p.publie_base_connaissances && !estEntreprise ? (
          <div className="mt-4">
            <ComplementsProjet projetId={p.id} />
          </div>
        ) : null}
        {onglet === 'soutenance' ? (
          <div className="flex flex-col gap-4">
            <EvaluationsProjet projetId={p.id} />
            {p.permissions.diriger && !soutenancesProjet.some((s) => s.statut.code !== 'ANNULEE') ? (
              <div className="flex justify-end">
                <Button
                  icon={<Presentation aria-hidden className="size-4" />}
                  onClick={() => {
                    setPlanifier(true)
                  }}
                >
                  Planifier la soutenance
                </Button>
              </div>
            ) : null}
            {soutenances.isPending ? (
              <ChargementPage label="Chargement…" />
            ) : soutenances.isError ? (
              <ErreurRequete erreur={soutenances.error} onRessayer={() => void soutenances.refetch()} />
            ) : soutenancesProjet.length ? (
              soutenancesProjet.map((s) => <SoutenanceCarte key={s.id} soutenance={s} gerer={p.permissions.diriger} />)
            ) : (
              <Card>
                <EmptyState icon={<Presentation aria-hidden className="size-6" />} title="Soutenance non planifiée" description="Le chef de département fixe la date, le lieu et le jury." />
              </Card>
            )}
          </div>
        ) : null}
        {onglet === 'historique' ? (
          <Card>
            <CardBody>
              <ol className="flex flex-col gap-3 border-l-2 border-border pl-4">
                {p.historique.map((h, i) => (
                  <li key={i} className="flex flex-col text-sm">
                    <span className="font-bold text-fg">{h.etat}</span>
                    <span className="text-xs text-fg-subtle">
                      {formatDateHeure(h.date)}
                      {h.auteur ? ` · ${h.auteur}` : ''}
                    </span>
                    {h.commentaire ? <span className="text-fg-muted">{h.commentaire}</span> : null}
                  </li>
                ))}
              </ol>
            </CardBody>
          </Card>
        ) : null}
      </div>
      {planifier ? (
        <PlanifierSoutenanceModal
          projets={[{ id: p.id, libelle: p.titre }]}
          onClose={() => {
            setPlanifier(false)
          }}
        />
      ) : null}
    </div>
  )
}
