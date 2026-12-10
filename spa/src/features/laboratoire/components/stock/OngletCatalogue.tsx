import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Archive, BookMarked, FolderTree, Pencil, Plus } from 'lucide-react'
import { Alert, Badge, Button, Card, CardBody, CardHeader, DataTable, Input, Modal, Pagination, SearchInput, Select, Textarea, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatFcfa, NON_RENSEIGNE } from '@/lib/format'
import { stockApi } from '../../api'
import type { Categorie, Modele } from '../../types'
import { useStockMutation } from './useStockMutation'

export function OngletCatalogue() {
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [modele, setModele] = useState<Modele | 'nouveau' | null>(null)
  const [categorie, setCategorie] = useState<Categorie | 'nouvelle' | null>(null)
  const modeles = useQuery({ queryKey: ['stock', 'catalogue', q, page], queryFn: () => stockApi.catalogue({ q, page, tous: 1 }), placeholderData: keepPreviousData })
  const categories = useQuery({ queryKey: ['stock', 'categories'], queryFn: () => stockApi.categories() })
  const desactivation = useStockMutation()
  const colonnes: Colonne<Modele>[] = [
    {
      cle: 'designation',
      titre: 'Modèle',
      rendu: (m) => (
        <span className="flex flex-col">
          <strong className="text-fg">{m.designation}</strong>
          <span className="text-xs text-fg-subtle">{[m.reference, m.fabricant].filter(Boolean).join(' · ') || NON_RENSEIGNE}</span>
        </span>
      ),
    },
    { cle: 'categorie', titre: 'Catégorie', rendu: (m) => m.categorie.libelle },
    { cle: 'suivi', titre: 'Suivi', rendu: (m) => m.mode_suivi.libelle },
    { cle: 'prix', titre: 'Prix indicatif', className: 'text-right', rendu: (m) => formatFcfa(m.prix_indicatif) },
    { cle: 'dispo', titre: 'Disponible', className: 'text-right', rendu: (m) => (m.actif ? m.disponible : <Badge>Retiré</Badge>) },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (m) => (
        <span className="inline-flex gap-1">
          <Button
            size="sm"
            variant="ghost"
            aria-label={`Modifier ${m.designation}`}
            icon={<Pencil aria-hidden className="size-4" />}
            onClick={() => {
              setModele(m)
            }}
          />
          {m.actif ? (
            <Button
              size="sm"
              variant="ghost"
              aria-label={`Retirer ${m.designation} du catalogue`}
              icon={<Archive aria-hidden className="size-4" />}
              onClick={() => {
                desactivation.mutate(() => stockApi.desactiverModele(m.id))
              }}
            />
          ) : null}
        </span>
      ),
    },
  ]
  return (
    <div className="grid grid-cols-1 gap-4 xl:grid-cols-[1fr_20rem]">
      <div className="flex flex-col gap-4">
        <div className="flex flex-wrap items-end gap-3">
          <div className="min-w-64 flex-1">
            <SearchInput
              value={q}
              onChange={(v) => {
                setQ(v)
                setPage(1)
              }}
              placeholder="Désignation, référence ou fabricant"
              label="Rechercher un modèle"
            />
          </div>
          <Button
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setModele('nouveau')
            }}
          >
            Ajouter un modèle
          </Button>
        </div>
        <Card>
          <DataTable
            legende="Catalogue des modèles"
            colonnes={colonnes}
            lignes={modeles.data?.data}
            cleLigne={(m) => m.id}
            chargement={modeles.isPending}
            vide={{ titre: 'Catalogue vide', icone: <BookMarked aria-hidden className="size-7" /> }}
          />
        </Card>
        {modeles.data && modeles.data.meta.last_page > 1 ? <Pagination meta={modeles.data.meta} onPage={setPage} /> : null}
      </div>
      <Card>
        <CardHeader title="Catégories" icon={<FolderTree aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          <ul className="flex flex-col gap-1">
            {(categories.data ?? []).map((c) => (
              <li key={c.id} className="flex items-center gap-2 text-sm">
                <span className={c.actif ? 'flex-1 text-fg' : 'flex-1 text-fg-subtle line-through'}>
                  {c.parent_id ? '↳ ' : ''}
                  {c.libelle}
                </span>
                <Button
                  size="sm"
                  variant="ghost"
                  aria-label={`Modifier ${c.libelle}`}
                  icon={<Pencil aria-hidden className="size-3.5" />}
                  onClick={() => {
                    setCategorie(c)
                  }}
                />
                {c.actif ? (
                  <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Désactiver ${c.libelle}`}
                    icon={<Archive aria-hidden className="size-3.5" />}
                    onClick={() => {
                      desactivation.mutate(() => stockApi.desactiverCategorie(c.id))
                    }}
                  />
                ) : null}
              </li>
            ))}
          </ul>
          <Button
            className="mt-3"
            size="sm"
            variant="secondary"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setCategorie('nouvelle')
            }}
          >
            Ajouter une catégorie
          </Button>
        </CardBody>
      </Card>
      {modele ? (
        <ModeleModal
          modele={modele === 'nouveau' ? null : modele}
          categories={(categories.data ?? []).filter((c) => c.actif)}
          onClose={() => {
            setModele(null)
          }}
        />
      ) : null}
      {categorie ? (
        <CategorieModal
          categorie={categorie === 'nouvelle' ? null : categorie}
          categories={(categories.data ?? []).filter((c) => c.actif)}
          onClose={() => {
            setCategorie(null)
          }}
        />
      ) : null}
    </div>
  )
}

function ModeleModal({ modele, categories, onClose }: { modele: Modele | null; categories: Categorie[]; onClose: () => void }) {
  const [v, setV] = useState({
    designation: modele?.designation ?? '',
    reference: modele?.reference ?? '',
    fabricant: modele?.fabricant ?? '',
    caracteristiques: modele?.caracteristiques ?? '',
    prix_indicatif: modele?.prix_indicatif === null || modele === null ? '' : String(modele.prix_indicatif),
    categorie_id: modele?.categorie.id ?? '',
    mode_suivi: modele?.mode_suivi.code ?? 'UNITAIRE',
  })
  const mutation = useStockMutation(onClose)
  const valide = v.designation.trim().length >= 2 && v.categorie_id
  return (
    <Modal
      open
      size="lg"
      title={modele ? `Modifier ${modele.designation}` : 'Ajouter un modèle au catalogue'}
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          disabled={!valide}
          onClick={() => {
            mutation.mutate(() => stockApi.enregistrerModele(modele?.id ?? null, { ...v, prix_indicatif: v.prix_indicatif === '' ? null : Number(v.prix_indicatif) }))
          }}
        >
          Enregistrer
        </Button>
      }
    >
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        {mutation.isError ? (
          <div className="sm:col-span-2">
            <Alert tone="danger">{messageErreur(mutation.error)}</Alert>
          </div>
        ) : null}
        <div className="sm:col-span-2">
          <Input
            placeholder="ex. Arduino Uno R3"
            id="modele-designation"
            label="Désignation"
            value={v.designation}
            onChange={(e) => {
              setV({ ...v, designation: e.target.value })
            }}
          />
        </div>
        <Input
          placeholder="ex. ARD-UNO-R3"
          id="modele-reference"
          label="Référence"
          value={v.reference}
          onChange={(e) => {
            setV({ ...v, reference: e.target.value })
          }}
        />
        <Input
          placeholder="ex. Arduino"
          id="modele-fabricant"
          label="Fabricant"
          value={v.fabricant}
          onChange={(e) => {
            setV({ ...v, fabricant: e.target.value })
          }}
        />
        <Select
          id="modele-categorie"
          label="Catégorie"
          placeholder="Choisir"
          options={categories.map((c) => ({ value: c.id, label: c.libelle }))}
          value={v.categorie_id}
          onChange={(e) => {
            setV({ ...v, categorie_id: e.target.value })
          }}
        />
        <Select
          id="modele-suivi"
          label="Suivi"
          options={[
            { value: 'UNITAIRE', label: "À l'unité (identifiant, étiquette)" },
            { value: 'PAR_LOT', label: 'Par lot (quantité)' },
          ]}
          value={v.mode_suivi}
          onChange={(e) => {
            setV({ ...v, mode_suivi: e.target.value as 'UNITAIRE' | 'PAR_LOT' })
          }}
        />
        <Input
          placeholder="ex. 9000"
          id="modele-prix"
          type="number"
          min={0}
          label="Prix indicatif (FCFA)"
          value={v.prix_indicatif}
          onChange={(e) => {
            setV({ ...v, prix_indicatif: e.target.value })
          }}
        />
        <div className="sm:col-span-2">
          <Textarea
            placeholder="ex. ATmega328P, 14 E/S numériques, 5 V"
            id="modele-caracteristiques"
            label="Caractéristiques"
            value={v.caracteristiques}
            onChange={(e) => {
              setV({ ...v, caracteristiques: e.target.value })
            }}
          />
        </div>
      </div>
    </Modal>
  )
}

function CategorieModal({ categorie, categories, onClose }: { categorie: Categorie | null; categories: Categorie[]; onClose: () => void }) {
  const [libelle, setLibelle] = useState(categorie?.libelle ?? '')
  const [parent, setParent] = useState(categorie?.parent_id ?? '')
  const mutation = useStockMutation(onClose)
  return (
    <Modal
      open
      title={categorie ? `Modifier ${categorie.libelle}` : 'Ajouter une catégorie'}
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          disabled={libelle.trim().length < 2}
          onClick={() => {
            mutation.mutate(() => stockApi.enregistrerCategorie(categorie?.id ?? null, { libelle: libelle.trim(), parent_id: parent || null }))
          }}
        >
          Enregistrer
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <Input
          placeholder="ex. Capteurs"
          id="categorie-libelle"
          label="Libellé"
          value={libelle}
          onChange={(e) => {
            setLibelle(e.target.value)
          }}
        />
        <Select
          id="categorie-parent"
          label="Catégorie parente (facultative)"
          placeholder="Aucune"
          options={categories.filter((c) => c.id !== categorie?.id).map((c) => ({ value: c.id, label: c.libelle }))}
          value={parent}
          onChange={(e) => {
            setParent(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}
