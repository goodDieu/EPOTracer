import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { BookOpenText, Plus } from 'lucide-react'
import { Link } from 'react-router'
import { Card, EmptyState, PageHeader, Pagination, SearchInput, Select, ChargementPage, ErreurRequete } from '@/components/ui'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { sujetsApi, type Portee } from '../api'
import { SujetCarte } from '../components/SujetCarte'
import { ExportMenu } from '@/features/rapports/ExportMenu'

interface ListeSujetsPageProps {
  portee: Portee
  eyebrow: string
  titre: string
  description: string
  creation?: string
  vide: string
  statuts?: { value: string; label: string }[]
}

/** Liste de sujets en cartes (catalogue, mes sujets, idées, département, évaluation). */
export function ListeSujetsPage({ portee, eyebrow, titre, description, creation, vide, statuts }: ListeSujetsPageProps) {
  const exportable = portee === 'departement' || portee === 'evaluation' || portee === 'miens'
  const { filtres, page, changer } = useFiltresUrl(['q', 'statut', 'type_projet'] as const)
  const liste = useQuery({
    queryKey: ['sujets', portee, filtres, page],
    queryFn: () => sujetsApi.lister(portee, { ...filtres, page, par_page: 12 }),
    placeholderData: keepPreviousData,
  })
  const sujets = liste.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow={eyebrow}
        title={titre}
        description={description}
        icon={<BookOpenText aria-hidden className="size-5" />}
        actions={
          <>
            {exportable ? <ExportMenu type="sujets" /> : null}
            {creation ? (
              <Link
                to="/sujets/nouveau"
                className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-forest bg-forest px-3.5 text-[0.9rem] font-bold text-on-primary hover:bg-forest-deep"
              >
                <Plus aria-hidden className="size-4" />
                {creation}
              </Link>
            ) : null}
          </>
        }
      />
      <div className="grid grid-cols-1 gap-3 md:grid-cols-3 md:items-end">
        <SearchInput
          value={filtres.q}
          onChange={(v) => {
            changer('q', v)
          }}
          placeholder="Titre, description ou mot clé"
          label="Rechercher un sujet"
        />
        <Select
          id={`filtre-type-${portee}`}
          label="Type"
          placeholder="PFA et PFE"
          options={[
            { value: 'PFA', label: "Projet de fin d'année (PFA)" },
            { value: 'PFE', label: "Projet de fin d'études (PFE)" },
          ]}
          value={filtres.type_projet}
          onChange={(e) => {
            changer('type_projet', e.target.value)
          }}
        />
        {statuts ? (
          <Select
            id={`filtre-statut-${portee}`}
            label="Statut"
            placeholder="Tous les statuts"
            options={statuts}
            value={filtres.statut}
            onChange={(e) => {
              changer('statut', e.target.value)
            }}
          />
        ) : null}
      </div>
      {liste.isPending ? (
        <ChargementPage label="Chargement des sujets…" />
      ) : liste.isError ? (
        <ErreurRequete erreur={liste.error} onRessayer={() => void liste.refetch()} />
      ) : sujets.length === 0 ? (
        <Card>
          <EmptyState icon={<BookOpenText aria-hidden className="size-6" />} title="Aucun sujet" description={vide} />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-3">
          {sujets.map((s) => (
            <SujetCarte key={s.id} sujet={s} />
          ))}
        </div>
      )}
      {liste.data && liste.data.meta.last_page > 1 ? (
        <Card>
          <Pagination
            meta={liste.data.meta}
            onPage={(p) => {
              changer('page', p)
            }}
          />
        </Card>
      ) : null}
    </div>
  )
}

const TOUS_STATUTS = [
  { value: 'BROUILLON', label: 'Brouillon' },
  { value: 'SOUMIS', label: 'Soumis' },
  { value: 'EN_EVALUATION', label: 'En évaluation' },
  { value: 'DISPONIBLE', label: 'Disponible' },
  { value: 'ATTRIBUE', label: 'Attribué' },
  { value: 'REFUSE', label: 'Refusé' },
  { value: 'RETIRE', label: 'Retiré' },
]

export const CataloguePage = () => (
  <ListeSujetsPage
    portee="catalogue"
    eyebrow="Espace étudiant"
    titre="Sujets du département"
    description="Les sujets validés par votre département. Le chef d'équipe ouvre un sujet pour le choisir : il est alors réservé à votre équipe."
    vide="Aucun sujet n'est encore disponible dans votre département."
    statuts={[
      { value: 'DISPONIBLE', label: 'Disponibles' },
      { value: 'ATTRIBUE', label: 'Déjà attribués' },
    ]}
  />
)

export const MesIdeesPage = () => (
  <ListeSujetsPage
    portee="miens"
    eyebrow="Espace étudiant"
    titre="Mes idées"
    description="Rédigez une idée de projet au format de la fiche officielle, soumettez-la au département et suivez son historique."
    creation="Nouvelle idée"
    vide="Votre équipe n'a pas encore proposé d'idée. Seul le chef d'équipe peut en rédiger une."
    statuts={TOUS_STATUTS}
  />
)

export const MesSujetsPage = () => (
  <ListeSujetsPage
    portee="miens"
    eyebrow="Espace enseignant"
    titre="Mes sujets"
    description="Vos propositions et les sujets que vous encadrez. Toute modification est reportée partout et conservée dans l'historique."
    creation="Proposer un sujet"
    vide="Vous n'avez encore proposé ni encadré aucun sujet."
    statuts={TOUS_STATUTS}
  />
)

export const PropositionsEntreprisePage = () => (
  <ListeSujetsPage
    portee="miens"
    eyebrow="Espace entreprise"
    titre="Propositions de sujets"
    description="Proposez des sujets aux départements de l'établissement et suivez leur évaluation."
    creation="Proposer un sujet"
    vide="Votre entreprise n'a pas encore proposé de sujet."
    statuts={TOUS_STATUTS}
  />
)

export const SujetsDepartementPage = () => (
  <ListeSujetsPage
    portee="departement"
    eyebrow="Espace enseignant"
    titre="Sujets du département"
    description="Tous les sujets soumis dans votre département. Ouvrez un sujet pour donner votre avis ou vous proposer comme encadrant ou co-encadrant si la place est libre."
    vide="Aucun sujet n'a encore été soumis dans votre département."
    statuts={TOUS_STATUTS.filter((s) => s.value !== 'BROUILLON')}
  />
)

export const ValidationSujetsPage = () => (
  <ListeSujetsPage
    portee="evaluation"
    eyebrow="Chef de département"
    titre="Validation des sujets"
    description="Les sujets soumis et en cours d'évaluation. Ouvrez l'évaluation pour recueillir l'avis des enseignants, puis acceptez ou refusez avec un motif."
    vide="Aucun sujet n'attend de décision."
    statuts={[
      { value: 'SOUMIS', label: 'Soumis' },
      { value: 'EN_EVALUATION', label: 'En évaluation' },
    ]}
  />
)
