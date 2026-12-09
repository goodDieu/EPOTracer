import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { UsersRound } from 'lucide-react'
import { Card, EmptyState, PageHeader, Pagination, SearchInput, Select, ChargementPage, ErreurRequete } from '@/components/ui'
import { enOptions, useClassesOptions, useDepartementsOptions } from '@/features/admin/hooks'
import { useUtilisateur } from '@/features/auth/hooks'
import { equipesApi } from '../api'
import { EquipeCard } from '../components/EquipeCard'
import { grilleEquipes } from '../grille'
import { ExportMenu } from '@/features/rapports/ExportMenu'

/** Équipes d'un département, en lecture : chef de département (le sien) ou administration (tous). */
export function EquipesDepartementPage() {
  const moi = useUtilisateur()
  const admin = moi.type_profil.code === 'ADMINISTRATEUR'
  const [q, setQ] = useState('')
  const [departement, setDepartement] = useState('')
  const [classe, setClasse] = useState('')
  const [page, setPage] = useState(1)
  const departements = useDepartementsOptions()
  const departementId = admin ? departement : (moi.chef_departement?.departement_id ?? '')
  const classes = useClassesOptions(departementId || undefined)

  const equipes = useQuery({
    queryKey: ['equipes', 'departement', departementId, classe, q, page],
    queryFn: () => equipesApi.departement({ departement_id: departementId, classe_id: classe, q, page, par_page: 12 }),
    placeholderData: keepPreviousData,
  })
  const liste = equipes.data?.data ?? []

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow={admin ? 'Administration' : `Département ${moi.chef_departement?.departement ?? ''}`}
        title={admin ? 'Équipes' : 'Équipes du département'}
        description="Les équipes formées cette année, leurs membres et leur chef."
        icon={<UsersRound aria-hidden className="size-5" />}
        actions={<ExportMenu type="equipes" />}
      />
      <div className="grid grid-cols-1 gap-3 md:grid-cols-3 md:items-end">
        <SearchInput
          value={q}
          onChange={(v) => {
            setQ(v)
            setPage(1)
          }}
          placeholder="Équipe ou étudiant"
          label="Rechercher une équipe"
        />
        {admin ? (
          <Select
            id="filtre-dep-equipes"
            label="Département"
            placeholder="Tous les départements"
            options={enOptions(departements.data)}
            value={departement}
            onChange={(e) => {
              setDepartement(e.target.value)
              setClasse('')
              setPage(1)
            }}
          />
        ) : null}
        <Select
          id="filtre-classe-equipes"
          label="Classe"
          placeholder="Toutes les classes"
          disabled={!departementId}
          options={enOptions(classes.data)}
          value={classe}
          onChange={(e) => {
            setClasse(e.target.value)
            setPage(1)
          }}
        />
      </div>
      {equipes.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : equipes.isError ? (
        <ErreurRequete erreur={equipes.error} onRessayer={() => void equipes.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<UsersRound aria-hidden className="size-6" />} title="Aucune équipe" description="Aucune équipe ne correspond à ces critères pour l'année ouverte." />
        </Card>
      ) : (
        <div className={grilleEquipes(liste.length)}>
          {liste.map((e) => (
            <EquipeCard key={e.id} equipe={e} large={liste.length === 1} lectureSeule />
          ))}
        </div>
      )}
      {equipes.data ? (
        <Card>
          <Pagination meta={equipes.data.meta} onPage={setPage} />
        </Card>
      ) : null}
    </div>
  )
}
