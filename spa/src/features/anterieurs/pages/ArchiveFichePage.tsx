import type { ReactNode } from 'react'
import { useNomFilAriane } from '@/components/layout/useNomFilAriane'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Archive, ArchiveRestore, Eye, EyeOff, GraduationCap, Lightbulb, ListChecks, Paperclip, Pencil, Trash2, Users, Wrench } from 'lucide-react'
import { Link, useNavigate, useParams } from 'react-router'
import { Alert, Badge, Button, Card, CardBody, CardHeader, ChargementPage, ErreurRequete, PageHeader, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDate } from '@/lib/format'
import { anterieursApi } from '../api'
import { Ressources } from '../components/Ressources'
import { RUBRIQUES } from '../types'

function Bloc({ titre, children }: { titre: string; children: ReactNode }) {
  return (
    <div>
      <h3 className="mb-1 text-xs font-bold tracking-wide text-fg-muted uppercase">{titre}</h3>
      <div className="text-[0.9rem] whitespace-pre-line text-fg">{children}</div>
    </div>
  )
}

/** Fiche d'un projet antérieur archivé : contenu, équipe, ressources et, pour les gestionnaires, publication. */
export function ArchiveFichePage() {
  const { id = '' } = useParams()
  const toast = useToast()
  const navigate = useNavigate()
  const client = useQueryClient()
  const archive = useQuery({ queryKey: ['projets-archives', id], queryFn: () => anterieursApi.lire(id) })
  useNomFilAriane(archive.data?.titre)
  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['projets-archives'] })
    void client.invalidateQueries({ queryKey: ['base-connaissances'] })
  }
  const publication = useMutation({
    mutationFn: (publie: boolean) => anterieursApi.publier(id, publie),
    onSuccess: (a) => {
      toast.show(a.publie ? 'Projet publié : il est visible de toute l’école.' : 'Projet retiré de la publication.', 'success')
      rafraichir()
    },
  })
  const corbeille = useMutation({
    mutationFn: () => anterieursApi.supprimer(id),
    onSuccess: () => {
      toast.show('Projet mis à la corbeille. Vous pouvez le restaurer depuis « Gérer ».', 'success')
      rafraichir()
      void navigate('/projets-anterieurs/gestion?statut=corbeille')
    },
  })

  if (archive.isPending) return <ChargementPage label="Chargement du projet…" />
  if (archive.isError) return <ErreurRequete erreur={archive.error} onRessayer={() => void archive.refetch()} />
  const a = archive.data
  const manquantes = a.completude.rubriques_manquantes

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow={`Projet antérieur · ${a.annee}`}
        title={a.titre}
        description={[a.departement.nom, a.filiere.nom, a.classe, a.type_projet?.libelle, a.reference].filter(Boolean).join(' · ')}
        icon={<Archive aria-hidden className="size-5" />}
        actions={
          a.permissions.modifier ? (
            <div className="flex flex-wrap gap-2">
              <Link
                to={`/projets-anterieurs/archives/${a.id}/modifier`}
                className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-surface px-3 text-[0.86rem] font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
              >
                <Pencil aria-hidden className="size-4" /> Modifier
              </Link>
              <Button
                variant={a.publie ? 'secondary' : 'primary'}
                loading={publication.isPending}
                icon={a.publie ? <EyeOff aria-hidden className="size-4" /> : <Eye aria-hidden className="size-4" />}
                onClick={() => {
                  publication.mutate(!a.publie)
                }}
              >
                {a.publie ? 'Retirer de la publication' : 'Publier'}
              </Button>
              <Button
                variant="ghost"
                loading={corbeille.isPending}
                icon={<Trash2 aria-hidden className="size-4" />}
                onClick={() => {
                  corbeille.mutate()
                }}
              >
                Corbeille
              </Button>
            </div>
          ) : undefined
        }
      />

      <div className="flex flex-wrap items-center gap-2">
        <Badge tone="violet" icon={<Archive aria-hidden className="size-3.5" />}>
          Archive
        </Badge>
        <Badge tone={a.publie ? 'success' : 'neutral'}>{a.publie ? `Publié${a.publie_le ? ` le ${formatDate(a.publie_le)}` : ''}` : 'Brouillon'}</Badge>
        {a.etat_prototype ? <Badge tone={a.etat_prototype.code === 'FONCTIONNEL' ? 'success' : a.etat_prototype.code === 'PARTIEL' ? 'warning' : 'neutral'}>Prototype {a.etat_prototype.libelle.toLowerCase()}</Badge> : null}
        {a.supprime ? (
          <Badge tone="danger" icon={<ArchiveRestore aria-hidden className="size-3.5" />}>
            À la corbeille
          </Badge>
        ) : null}
      </div>
      {publication.isError ? <Alert tone="danger">{messageErreur(publication.error)}</Alert> : null}
      {a.permissions.modifier && manquantes.length ? (
        <Alert tone="info" title={`Fiche complète à ${a.completude.pourcentage} %`}>
          À compléter pour l’équipe suivante : {manquantes.map((r) => RUBRIQUES[r] ?? r).join(', ')}.
        </Alert>
      ) : null}

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1fr_340px]">
        <div className="flex flex-col gap-6">
          <Card>
            <CardHeader title="Le projet" icon={<Lightbulb aria-hidden className="size-4 text-forest" />} />
            <CardBody className="flex flex-col gap-4">
              <Bloc titre="Résumé">{a.resume}</Bloc>
              {a.objectifs ? <Bloc titre="Objectifs">{a.objectifs}</Bloc> : null}
              {a.resultats ? <Bloc titre="Résultats obtenus">{a.resultats}</Bloc> : null}
              {a.mots_cles.length ? (
                <ul className="flex flex-wrap gap-1.5" aria-label="Mots clés">
                  {a.mots_cles.map((m) => (
                    <li key={m} className="rounded-full bg-surface-strong px-2.5 py-0.5 text-xs text-fg-muted">
                      {m}
                    </li>
                  ))}
                </ul>
              ) : null}
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Pour l’équipe qui reprendra le sujet" icon={<ListChecks aria-hidden className="size-4 text-forest" />} />
            <CardBody className="flex flex-col gap-4">
              <Bloc titre="Difficultés rencontrées">{a.difficultes ?? <span className="text-fg-muted">Non renseigné</span>}</Bloc>
              <Bloc titre="Pistes d’amélioration">{a.pistes_amelioration ?? <span className="text-fg-muted">Non renseigné</span>}</Bloc>
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Ressources" icon={<Paperclip aria-hidden className="size-4 text-forest" />} />
            <CardBody>
              <Ressources
                ressources={a.ressources}
                peutAjouter={a.permissions.completer && !a.supprime}
                ajouter={(libelle, fichier, url) => anterieursApi.ajouterRessource(a.id, libelle, fichier, url)}
                onChange={() => void archive.refetch()}
              />
            </CardBody>
          </Card>
        </div>
        <aside className="flex flex-col gap-4">
          <Card>
            <CardHeader title="Équipe" icon={<Users aria-hidden className="size-4 text-forest" />} />
            <CardBody className="flex flex-col gap-3 text-[0.88rem]">
              {a.etudiants.length ? (
                <ul className="flex flex-col gap-1">
                  {a.etudiants.map((e) => (
                    <li key={e}>{e}</li>
                  ))}
                </ul>
              ) : (
                <p className="text-fg-muted">Étudiants non renseignés</p>
              )}
            </CardBody>
          </Card>
          <Card>
            <CardHeader title="Encadrement" icon={<GraduationCap aria-hidden className="size-4 text-forest" />} />
            <CardBody className="flex flex-col gap-1 text-[0.88rem]">
              {a.encadrants.length ? a.encadrants.map((e) => <p key={e}>{e}</p>) : <p className="text-fg-muted">Non renseigné</p>}
              {a.entreprise ? <p className="mt-2 text-fg-muted">Entreprise partenaire : {a.entreprise}</p> : null}
            </CardBody>
          </Card>
          {a.materiel.length ? (
            <Card>
              <CardHeader title="Matériel utilisé" icon={<Wrench aria-hidden className="size-4 text-forest" />} />
              <CardBody>
                <ul className="flex flex-col gap-1 text-[0.88rem]">
                  {a.materiel.map((m) => (
                    <li key={m.designation}>{m.designation}</li>
                  ))}
                </ul>
              </CardBody>
            </Card>
          ) : null}
        </aside>
      </div>
    </div>
  )
}

export default ArchiveFichePage
