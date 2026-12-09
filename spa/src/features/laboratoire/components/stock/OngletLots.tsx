import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { PackagePlus, SlidersHorizontal, Layers } from 'lucide-react'
import { Alert, Button, Card, DataTable, Input, Modal, Pagination, SearchInput, Select, Textarea, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { stockApi } from '../../api'
import type { Lot } from '../../types'
import { useReferencesStock } from './useReferencesStock'
import { useStockMutation } from './useStockMutation'

export function OngletLots() {
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [entree, setEntree] = useState(false)
  const [ajustement, setAjustement] = useState<Lot | null>(null)
  const lots = useQuery({ queryKey: ['stock', 'lots', q, page], queryFn: () => stockApi.lots({ q, page }), placeholderData: keepPreviousData })
  const colonnes: Colonne<Lot>[] = [
    { cle: 'modele', titre: 'Consommable', rendu: (l) => <strong className="text-fg">{l.modele.designation}</strong> },
    { cle: 'emplacement', titre: 'Emplacement', rendu: (l) => l.emplacement.nom },
    { cle: 'total', titre: 'Total', className: 'text-right', rendu: (l) => l.quantite_totale },
    { cle: 'reserve', titre: 'Réservé', className: 'text-right', rendu: (l) => l.quantite_reservee },
    { cle: 'dispo', titre: 'Disponible', className: 'text-right', rendu: (l) => <strong>{l.quantite_disponible}</strong> },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (l) => (
        <Button
          size="sm"
          variant="ghost"
          icon={<SlidersHorizontal aria-hidden className="size-4" />}
          onClick={() => {
            setAjustement(l)
          }}
        >
          Ajuster
        </Button>
      ),
    },
  ]
  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="min-w-64 flex-1">
          <SearchInput
            value={q}
            onChange={(v) => {
              setQ(v)
              setPage(1)
            }}
            placeholder="Consommable"
            label="Rechercher un lot"
          />
        </div>
        <Button
          icon={<PackagePlus aria-hidden className="size-4" />}
          onClick={() => {
            setEntree(true)
          }}
        >
          Entrée de consommables
        </Button>
      </div>
      <Card>
        <DataTable
          legende="Lots de consommables"
          colonnes={colonnes}
          lignes={lots.data?.data}
          cleLigne={(l) => l.id}
          chargement={lots.isPending}
          vide={{ titre: 'Aucun lot', icone: <Layers aria-hidden className="size-7" /> }}
        />
      </Card>
      {lots.data && lots.data.meta.last_page > 1 ? <Pagination meta={lots.data.meta} onPage={setPage} /> : null}
      {entree ? (
        <EntreeLot
          onClose={() => {
            setEntree(false)
          }}
        />
      ) : null}
      {ajustement ? (
        <AjustementLot
          lot={ajustement}
          onClose={() => {
            setAjustement(null)
          }}
        />
      ) : null}
    </div>
  )
}

function EntreeLot({ onClose }: { onClose: () => void }) {
  const { modeles, emplacements } = useReferencesStock()
  const [v, setV] = useState({ modele_id: '', emplacement_id: '', quantite: '', motif: '' })
  const mutation = useStockMutation(onClose)
  const valide = v.modele_id && v.emplacement_id && Number(v.quantite) >= 1
  return (
    <Modal
      open
      title="Entrée de consommables"
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          disabled={!valide}
          icon={<PackagePlus aria-hidden className="size-4" />}
          onClick={() => {
            mutation.mutate(() => stockApi.entreeLot({ ...v, quantite: Number(v.quantite) }))
          }}
        >
          Enregistrer l'entrée
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <Select
          id="lot-modele"
          label="Consommable (suivi par lot)"
          placeholder="Choisir"
          options={modeles.filter((m) => m.mode_suivi.code === 'PAR_LOT').map((m) => ({ value: m.id, label: m.designation }))}
          value={v.modele_id}
          onChange={(e) => {
            setV({ ...v, modele_id: e.target.value })
          }}
        />
        <Select
          id="lot-emplacement"
          label="Emplacement"
          placeholder="Choisir"
          options={emplacements}
          value={v.emplacement_id}
          onChange={(e) => {
            setV({ ...v, emplacement_id: e.target.value })
          }}
        />
        <Input
          placeholder="ex. 200"
          id="lot-quantite"
          type="number"
          min={1}
          label="Quantité reçue"
          value={v.quantite}
          onChange={(e) => {
            setV({ ...v, quantite: e.target.value })
          }}
        />
        <Textarea
          placeholder="ex. Livraison du fournisseur"
          id="lot-motif"
          label="Commentaire (facultatif)"
          value={v.motif}
          onChange={(e) => {
            setV({ ...v, motif: e.target.value })
          }}
        />
      </div>
    </Modal>
  )
}

function AjustementLot({ lot, onClose }: { lot: Lot; onClose: () => void }) {
  const [delta, setDelta] = useState('')
  const [motif, setMotif] = useState('')
  const mutation = useStockMutation(onClose)
  const valide = delta !== '' && Number(delta) !== 0 && motif.trim().length >= 3
  return (
    <Modal
      open
      title={`Ajuster le lot — ${lot.modele.designation}`}
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          disabled={!valide}
          icon={<SlidersHorizontal aria-hidden className="size-4" />}
          onClick={() => {
            mutation.mutate(() => stockApi.ajusterLot(lot.id, Number(delta), motif.trim()))
          }}
        >
          Ajuster
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <p className="text-sm text-fg-muted">
          Stock actuel : {lot.quantite_totale} (dont {lot.quantite_reservee} réservés). Le stock ne peut pas descendre sous la quantité réservée.
        </p>
        <Input
          placeholder="ex. -3"
          id="ajustement-delta"
          type="number"
          label="Variation (négative pour une perte)"
          value={delta}
          onChange={(e) => {
            setDelta(e.target.value)
          }}
        />
        <Textarea
          placeholder="ex. Casse lors d’une séance de TP"
          id="ajustement-motif"
          label="Motif"
          value={motif}
          onChange={(e) => {
            setMotif(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}
