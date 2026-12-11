import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Building2, Network, Save, School, UsersRound } from 'lucide-react'
import { Alert, Button, Card, CardBody, CardHeader, ChargementPage, ErreurRequete, Input, PageHeader, Tabs, useToast } from '@/components/ui'
import { CrudSection, type ApiCrud } from '@/features/admin/components/CrudSection'
import type { Classe, Departement, Filiere } from '@/features/admin/types'
import { messageErreur } from '@/features/auth/errors'
import { api } from '@/lib/api'
import type { Page } from '@/lib/types'

/** Ressource du département du chef : la liste complète tient sur une page. */
function ressourceChef<T>(chemin: string): ApiCrud<T> {
  return {
    lister: async () => {
      const r = await api.get<{ data: T[] }>(chemin)
      return { data: r.data, meta: { current_page: 1, last_page: 1, per_page: r.data.length, total: r.data.length } } satisfies Page<T>
    },
    creer: async (donnees) => (await api.post<{ data: T }>(chemin, donnees)).data,
    modifier: async (id, donnees) => (await api.patch<{ data: T }>(`${chemin}/${id}`, donnees)).data,
    supprimer: (id) => api.delete<null>(`${chemin}/${id}`),
  }
}

type Onglet = 'regles' | 'filieres' | 'classes'

/** Chef de département : règles de constitution des équipes, filières et classes de son département (comme dans la v1). */
export default function DepartementPage() {
  const [onglet, setOnglet] = useState<Onglet>('regles')
  const departement = useQuery({ queryKey: ['departement'], queryFn: async () => (await api.get<{ data: Departement }>('/departement')).data })
  const filieres = useQuery({ queryKey: ['references', 'departement-filieres'], queryFn: async () => (await api.get<{ data: Filiere[] }>('/departement/filieres')).data })

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-6">
      <PageHeader
        eyebrow="Département"
        title={departement.data ? `Département ${departement.data.nom}` : 'Mon département'}
        description="Taille maximale des équipes par type de projet, filières et classes de votre département."
        icon={<Building2 aria-hidden className="size-5" />}
      />
      <Tabs<Onglet>
        label="Rubriques du département"
        actif={onglet}
        onChange={setOnglet}
        onglets={[
          { cle: 'regles', libelle: 'Règles des équipes', icone: <UsersRound aria-hidden className="size-4" /> },
          { cle: 'filieres', libelle: 'Filières', icone: <Network aria-hidden className="size-4" /> },
          { cle: 'classes', libelle: 'Classes', icone: <School aria-hidden className="size-4" /> },
        ]}
      />
      <div role="tabpanel" aria-labelledby={`onglet-${onglet}`}>
        {onglet === 'regles' ? (
          departement.isPending ? (
            <ChargementPage />
          ) : departement.isError ? (
            <ErreurRequete erreur={departement.error} onRessayer={() => void departement.refetch()} />
          ) : (
            <Regles departement={departement.data} />
          )
        ) : null}
        {onglet === 'filieres' ? (
          <CrudSection<Filiere>
            cle="departement-filieres"
            api={ressourceChef<Filiere>('/departement/filieres')}
            article={{ un: 'une filière', le: 'la filière' }}
            icone={<Network aria-hidden className="size-7" />}
            recherche={false}
            libelle={(f) => f.nom}
            valeurs={(f) => ({ nom: f.nom, description: f.description ?? '' })}
            champs={[
              { nom: 'nom', libelle: 'Nom', requis: true, placeholder: 'ex. Génie logiciel' },
              { nom: 'description', libelle: 'Description', type: 'textarea', placeholder: 'ex. Formation orientée développement logiciel' },
            ]}
            colonnes={[
              { cle: 'nom', titre: 'Filière', rendu: (f) => <span className="font-medium">{f.nom}</span> },
              { cle: 'classes', titre: 'Classes', rendu: (f) => f.nombre_classes ?? 0 },
            ]}
          />
        ) : null}
        {onglet === 'classes' ? (
          <CrudSection<Classe>
            cle="departement-classes"
            api={ressourceChef<Classe>('/departement/classes')}
            article={{ un: 'une classe', le: 'la classe' }}
            icone={<School aria-hidden className="size-7" />}
            recherche={false}
            libelle={(c) => `${c.nom} (${c.filiere.nom})`}
            valeurs={(c) => ({ nom: c.nom, filiere_id: c.filiere.id })}
            champs={[
              {
                nom: 'filiere_id',
                libelle: 'Filière',
                type: 'select',
                requis: true,
                options: (filieres.data ?? []).map((f) => ({ value: f.id, label: f.nom })),
                aide: (filieres.data ?? []).length === 0 ? "Créez d'abord une filière dans l'onglet Filières." : 'Une filière peut avoir plusieurs classes ; un nom de classe est unique dans sa filière.',
              },
              { nom: 'nom', libelle: 'Nom', requis: true, placeholder: 'ex. CI1 GL' },
            ]}
            colonnes={[
              { cle: 'filiere', titre: 'Filière', rendu: (c) => c.filiere.nom },
              { cle: 'nom', titre: 'Classe', rendu: (c) => <span className="font-medium">{c.nom}</span> },
            ]}
          />
        ) : null}
      </div>
    </div>
  )
}

function Regles({ departement }: { departement: Departement }) {
  const toast = useToast()
  const client = useQueryClient()
  const [valeurs, setValeurs] = useState(() => Object.fromEntries((departement.regles ?? []).map((r) => [r.type_projet, String(r.taille_equipe_max)])))
  const enregistrement = useMutation({
    mutationFn: () => api.put('/departement/regles', { regles: Object.entries(valeurs).map(([type_projet, v]) => ({ type_projet, taille_equipe_max: Number(v) })) }),
    onSuccess: () => {
      toast.show('Règles des équipes enregistrées.', 'success')
      void client.invalidateQueries({ queryKey: ['departement'] })
    },
  })
  return (
    <Card>
      <CardHeader title="Taille maximale des équipes" description="Le chef d'équipe ne peut pas inviter au-delà." icon={<UsersRound aria-hidden className="size-4 text-forest" />} />
      <CardBody>
        <form
          className="flex flex-col gap-4"
          onSubmit={(e) => {
            e.preventDefault()
            enregistrement.mutate()
          }}
        >
          {enregistrement.isError ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {(departement.regles ?? []).map((r) => (
              <Input
                key={r.type_projet}
                id={`regle-${r.type_projet}`}
                type="number"
                min={1}
                max={20}
                placeholder="ex. 4"
                label={`${r.libelle} (${r.type_projet})`}
                value={valeurs[r.type_projet] ?? ''}
                onChange={(e) => {
                  setValeurs((v) => ({ ...v, [r.type_projet]: e.target.value }))
                }}
              />
            ))}
          </div>
          <div className="flex justify-end">
            <Button type="submit" loading={enregistrement.isPending} icon={<Save aria-hidden className="size-4" />}>
              Enregistrer
            </Button>
          </div>
        </form>
      </CardBody>
    </Card>
  )
}
