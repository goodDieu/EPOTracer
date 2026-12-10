import { useEffect, useState, type ReactNode } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Save, Trash2 } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { Alert, Button, Card, ConfirmDialog, DataTable, IconButton, Input, Modal, Pagination, SearchInput, Select, Textarea, useToast, type Colonne } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import type { Page } from '@/lib/types'

export interface ChampFormulaire {
  nom: string
  libelle: string
  type?: 'text' | 'number' | 'date' | 'textarea' | 'select'
  requis?: boolean
  options?: { value: string; label: string }[]
  aide?: string
  placeholder?: string
  /** Champ affiché seulement à la création. */
  creationSeulement?: boolean
}

export interface ApiCrud<T> {
  lister: (filtres: Record<string, string | number>) => Promise<Page<T>>
  creer: (donnees: Record<string, unknown>) => Promise<T>
  modifier: (id: string, donnees: Record<string, unknown>) => Promise<T>
  supprimer: (id: string) => Promise<unknown>
}

interface CrudSectionProps<T extends { id: string }> {
  cle: string
  api: ApiCrud<T>
  colonnes: Colonne<T>[]
  champs: ChampFormulaire[]
  /** « un département », « une classe »… */
  article: { un: string; le: string }
  libelle: (element: T) => string
  valeurs: (element: T) => Record<string, string>
  filtres?: ReactNode
  parametres?: Record<string, string>
  actions?: (element: T) => ReactNode
  icone: ReactNode
  recherche?: boolean
  suppressible?: (element: T) => boolean
}

/**
 * Section d'administration générique : liste paginée avec recherche,
 * création et modification dans une modale, suppression confirmée.
 */
export function CrudSection<T extends { id: string }>(props: CrudSectionProps<T>) {
  const { cle, api, colonnes, champs, article, libelle, valeurs, filtres, parametres = {}, actions, icone, recherche = true, suppressible } = props
  const toast = useToast()
  const client = useQueryClient()
  const [q, setQ] = useState('')
  const cleFiltres = JSON.stringify([q, parametres])
  const [pagination, setPagination] = useState({ cle: cleFiltres, page: 1 })
  // Un changement de recherche ou de filtre ramène à la première page.
  const page = pagination.cle === cleFiltres ? pagination.page : 1
  const setPage = (p: number) => {
    setPagination({ cle: cleFiltres, page: p })
  }
  const [formulaire, setFormulaire] = useState<{ ouvert: boolean; element: T | null }>({ ouvert: false, element: null })
  const [aSupprimer, setASupprimer] = useState<T | null>(null)

  const liste = useQuery({
    queryKey: ['admin', cle, q, page, parametres],
    queryFn: () => api.lister({ ...parametres, q, page }),
    placeholderData: keepPreviousData,
  })

  const invalider = () => {
    void client.invalidateQueries({ queryKey: ['admin'] })
    void client.invalidateQueries({ queryKey: ['references'] })
  }

  const suppression = useMutation({
    mutationFn: (id: string) => api.supprimer(id),
    onSuccess: () => {
      toast.show(`${capitaliser(article.le)} a été supprimé(e).`, 'success')
      setASupprimer(null)
      invalider()
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
      setASupprimer(null)
    },
  })

  const toutesColonnes: Colonne<T>[] = [
    ...colonnes,
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (e) => (
        <div className="flex justify-end gap-1">
          {actions?.(e)}
          <IconButton
            label={`Modifier ${libelle(e)}`}
            onClick={() => {
              setFormulaire({ ouvert: true, element: e })
            }}
          >
            <Pencil aria-hidden className="size-4" />
          </IconButton>
          {(suppressible?.(e) ?? true) ? (
            <IconButton
              label={`Supprimer ${libelle(e)}`}
              onClick={() => {
                setASupprimer(e)
              }}
            >
              <Trash2 aria-hidden className="size-4 text-danger" />
            </IconButton>
          ) : null}
        </div>
      ),
    },
  ]

  return (
    <Card>
      <div className="flex flex-col gap-3 border-b border-border p-4 md:flex-row md:items-end md:justify-between">
        <div className="flex flex-1 flex-col gap-3 md:flex-row md:items-end">
          {recherche ? <SearchInput value={q} onChange={setQ} placeholder="Rechercher" label={`Rechercher ${article.un}`} /> : null}
          {filtres}
        </div>
        <Button
          icon={<Plus aria-hidden className="size-4" />}
          onClick={() => {
            setFormulaire({ ouvert: true, element: null })
          }}
        >
          Ajouter {article.un}
        </Button>
      </div>
      <DataTable
        legende={`Liste : ${article.un}`}
        colonnes={toutesColonnes}
        lignes={liste.data?.data}
        cleLigne={(e) => e.id}
        chargement={liste.isPending}
        vide={{ titre: `Aucun élément pour l'instant`, description: `Ajoutez ${article.un} pour commencer.`, icone }}
      />
      {liste.data ? <Pagination meta={liste.data.meta} onPage={setPage} /> : null}

      <FormulaireCrud
        ouvert={formulaire.ouvert}
        element={formulaire.element}
        champs={champs}
        article={article}
        libelle={libelle}
        valeurs={valeurs}
        defauts={parametres}
        onClose={() => {
          setFormulaire({ ouvert: false, element: null })
        }}
        enregistrer={(donnees) => (formulaire.element ? api.modifier(formulaire.element.id, donnees) : api.creer(donnees))}
        onSucces={() => {
          toast.show(formulaire.element ? 'Modifications enregistrées.' : `${capitaliser(article.un)} a été ajouté(e).`, 'success')
          setFormulaire({ ouvert: false, element: null })
          invalider()
        }}
      />

      {aSupprimer ? (
        <ConfirmDialog
          open
          title={`Supprimer ${article.un}`}
          confirmLabel="Supprimer"
          loading={suppression.isPending}
          onClose={() => {
            setASupprimer(null)
          }}
          onConfirm={() => {
            suppression.mutate(aSupprimer.id)
          }}
        >
          <p>« {libelle(aSupprimer)} » sera supprimé(e). La suppression est refusée si des éléments y sont encore rattachés.</p>
        </ConfirmDialog>
      ) : null}
    </Card>
  )
}

interface FormulaireCrudProps<T> {
  ouvert: boolean
  element: T | null
  champs: ChampFormulaire[]
  article: { un: string; le: string }
  libelle: (element: T) => string
  valeurs: (element: T) => Record<string, string>
  defauts: Record<string, string>
  onClose: () => void
  enregistrer: (donnees: Record<string, unknown>) => Promise<unknown>
  onSucces: () => void
}

function FormulaireCrud<T>({ ouvert, element, champs, article, libelle, valeurs, defauts, onClose, enregistrer, onSucces }: FormulaireCrudProps<T>) {
  const visibles = champs.filter((c) => !(element && c.creationSeulement))
  const vides = Object.fromEntries(champs.map((c) => [c.nom, defauts[c.nom] ?? '']))
  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<Record<string, string>>({ defaultValues: vides })

  useEffect(() => {
    if (ouvert) reset(element ? { ...vides, ...valeurs(element) } : vides)
    // eslint-disable-next-line react-hooks/exhaustive-deps -- réinitialisation à l'ouverture uniquement
  }, [ouvert, element])

  const mutation = useMutation({
    mutationFn: (v: Record<string, string>) => {
      const donnees: Record<string, unknown> = {}
      for (const c of visibles) {
        const valeur = v[c.nom] ?? ''
        donnees[c.nom] = valeur === '' ? null : c.type === 'number' ? Number(valeur) : valeur
      }
      return enregistrer(donnees)
    },
    onSuccess: onSucces,
    onError: (e) => {
      appliquerErreursChamps(
        e,
        setError,
        visibles.map((c) => c.nom),
      )
    },
  })

  const erreurGenerale = mutation.isError && Object.keys(errors).length === 0 ? messageErreur(mutation.error) : null

  return (
    <Modal
      open={ouvert}
      title={element ? `Modifier ${libelle(element)}` : `Ajouter ${article.un}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" form="formulaire-crud" loading={mutation.isPending} icon={<Save aria-hidden className="size-4" />}>
            Enregistrer
          </Button>
        </>
      }
    >
      <form
        id="formulaire-crud"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          const manquant = visibles.find((c) => c.requis && !(v[c.nom] ?? '').trim())
          if (manquant) {
            setError(manquant.nom, { message: `Ce champ est obligatoire.` })
            return
          }
          mutation.mutate(v)
        })}
      >
        {erreurGenerale ? <Alert tone="danger">{erreurGenerale}</Alert> : null}
        {visibles.map((c) => {
          const commun = { id: `champ-${c.nom}`, label: c.requis ? c.libelle : `${c.libelle} (facultatif)`, error: errors[c.nom]?.message, hint: c.aide }
          if (c.type === 'select') {
            return <Select key={c.nom} {...commun} options={c.options ?? []} placeholder="Choisir…" {...register(c.nom)} />
          }
          if (c.type === 'textarea') {
            return <Textarea key={c.nom} {...commun} placeholder={c.placeholder} {...register(c.nom)} />
          }
          return <Input key={c.nom} {...commun} type={c.type ?? 'text'} placeholder={c.placeholder} {...register(c.nom)} />
        })}
      </form>
    </Modal>
  )
}

function capitaliser(texte: string): string {
  return texte.charAt(0).toUpperCase() + texte.slice(1)
}
