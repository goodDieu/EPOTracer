import { lazy, Suspense, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ArrowRightLeft, Camera, ScanLine, Boxes, FileDown, FileUp, PackagePlus, PackageX, Printer, Wrench } from 'lucide-react'
import { Alert, Badge, Button, Card, ChargementPage, DataTable, FileDropzone, Input, Modal, Pagination, SearchInput, Select, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { MotifModal } from '@/features/suivi/components/MotifModal'
import { formatDateHeure, NON_RENSEIGNE } from '@/lib/format'
import { stockApi } from '../../api'
import { ORIGINES, TON_ETAT } from '../../statut'
import type { Composant } from '../../types'
import { useReferencesStock } from './useReferencesStock'
import { useStockMutation } from './useStockMutation'
import { identifiantDepuisLecture } from './lectureEtiquette'

// Caméra et décodeur chargés seulement à l'ouverture du scanner.
const ScannerEtiquette = lazy(() => import('./ScannerEtiquette').then((m) => ({ default: m.ScannerEtiquette })))

const ETATS = [
  { value: 'DISPONIBLE', label: 'Disponible' },
  { value: 'RESERVE', label: 'Réservé' },
  { value: 'REMIS', label: 'Remis à un projet' },
  { value: 'HORS_SERVICE', label: 'Hors service' },
  { value: 'REBUT', label: 'Au rebut' },
  { value: 'SORTI', label: 'Sorti du stock' },
]

type Action = { type: 'deplacer' | 'hors-service' | 'retirer'; composant: Composant } | { type: 'ajout' | 'import' } | null

export function OngletComposants() {
  const [q, setQ] = useState('')
  const [etat, setEtat] = useState('')
  const [page, setPage] = useState(1)
  const [selection, setSelection] = useState<string[]>([])
  const [action, setAction] = useState<Action>(null)
  const [fiche, setFiche] = useState<{ id?: string; identifiant?: string } | null>(() => {
    const lue = new URLSearchParams(window.location.search).get('etiquette')
    return lue ? { identifiant: identifiantDepuisLecture(lue) } : null
  })
  const [etiquette, setEtiquette] = useState('')
  const [impression, setImpression] = useState(false)
  const [scanner, setScanner] = useState(false)
  const [parametres, setParametres] = useSearchParams()
  const etiquetteUrl = parametres.get('etiquette')

  // QR code lu par l'appareil photo du téléphone : /etiquette/ID redirige ici avec ?etiquette=ID.
  // La fiche s'ouvre dès l'affichage, puis le paramètre est retiré de l'adresse.
  useEffect(() => {
    if (!etiquetteUrl) return
    setParametres(
      (p) => {
        p.delete('etiquette')
        return p
      },
      { replace: true },
    )
  }, [etiquetteUrl, setParametres])
  const composants = useQuery({ queryKey: ['stock', 'composants', q, etat, page], queryFn: () => stockApi.composants({ q, etat, page }), placeholderData: keepPreviousData })
  const mutation = useStockMutation(() => {
    setAction(null)
  })
  const basculer = (id: string) => {
    setSelection((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]))
  }

  const colonnes: Colonne<Composant>[] = [
    {
      cle: 'choix',
      titre: 'Étiquette',
      rendu: (c) => (
        <input
          type="checkbox"
          aria-label={`Sélectionner ${c.identifiant}`}
          className="size-4 accent-[var(--color-forest)]"
          checked={selection.includes(c.id)}
          onChange={() => {
            basculer(c.id)
          }}
        />
      ),
    },
    {
      cle: 'composant',
      titre: 'Composant',
      rendu: (c) => (
        <span className="flex flex-col">
          <strong className="text-fg">{c.modele.designation}</strong>
          <span className="text-xs text-fg-subtle">
            <button
              type="button"
              className="font-bold text-forest hover:underline"
              onClick={() => {
                setFiche({ id: c.id })
              }}
            >
              {c.identifiant}
            </button>
            {c.modele.reference ? ` · ${c.modele.reference}` : ''}
          </span>
        </span>
      ),
    },
    { cle: 'emplacement', titre: 'Emplacement', rendu: (c) => c.emplacement?.nom ?? (c.proprietaire ? `Chez ${c.proprietaire}` : NON_RENSEIGNE) },
    { cle: 'origine', titre: 'Origine', rendu: (c) => `${c.origine.libelle} · ${c.propriete.libelle}` },
    { cle: 'etat', titre: 'État', rendu: (c) => <Badge tone={TON_ETAT[c.etat.code]}>{c.etat.libelle}</Badge> },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (c) =>
        ['DISPONIBLE', 'HORS_SERVICE'].includes(c.etat.code) ? (
          <span className="inline-flex gap-1">
            <Button
              size="sm"
              variant="ghost"
              aria-label={`Déplacer ${c.identifiant}`}
              icon={<ArrowRightLeft aria-hidden className="size-4" />}
              onClick={() => {
                setAction({ type: 'deplacer', composant: c })
              }}
            />
            {c.etat.code === 'DISPONIBLE' ? (
              <Button
                size="sm"
                variant="ghost"
                aria-label={`Mettre ${c.identifiant} hors service`}
                icon={<Wrench aria-hidden className="size-4" />}
                onClick={() => {
                  setAction({ type: 'hors-service', composant: c })
                }}
              />
            ) : null}
            <Button
              size="sm"
              variant="ghost"
              aria-label={`Retirer ${c.identifiant} du stock`}
              icon={<PackageX aria-hidden className="size-4" />}
              onClick={() => {
                setAction({ type: 'retirer', composant: c })
              }}
            />
          </span>
        ) : null,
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
            placeholder="Identifiant, désignation ou référence"
            label="Rechercher un composant"
          />
        </div>
        <div className="w-52">
          <Select
            id="filtre-etat"
            label="État"
            placeholder="Tous les états"
            options={ETATS}
            value={etat}
            onChange={(e) => {
              setEtat(e.target.value)
              setPage(1)
            }}
          />
        </div>
        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(e) => {
            e.preventDefault()
            // Saisie à la main ou douchette (qui tape le code puis Entrée) : identifiant brut ou adresse du QR code.
            const identifiant = identifiantDepuisLecture(etiquette)
            if (identifiant) setFiche({ identifiant })
          }}
        >
          <div className="w-full min-w-0 sm:w-48">
            <Input
              id="lecture-etiquette"
              label="Lire une étiquette"
              placeholder="ex. EPO-26-7FK2QA"
              value={etiquette}
              onChange={(e) => {
                setEtiquette(e.target.value)
              }}
            />
          </div>
          <Button type="submit" variant="secondary" icon={<ScanLine aria-hidden className="size-4" />}>
            Ouvrir
          </Button>
          <Button
            variant="secondary"
            icon={<Camera aria-hidden className="size-4" />}
            onClick={() => {
              setScanner(true)
            }}
          >
            Scanner
          </Button>
        </form>
        <Button
          variant="secondary"
          icon={<FileUp aria-hidden className="size-4" />}
          onClick={() => {
            setAction({ type: 'import' })
          }}
        >
          Importer
        </Button>
        <Button
          icon={<PackagePlus aria-hidden className="size-4" />}
          onClick={() => {
            setAction({ type: 'ajout' })
          }}
        >
          Enregistrer des composants
        </Button>
      </div>
      {selection.length ? (
        <div className="flex flex-wrap items-center gap-3 rounded-xl bg-forest-soft px-4 py-2 text-sm text-forest">
          <span className="font-bold">{selection.length} composant(s) sélectionné(s)</span>
          <Button
            size="sm"
            loading={impression}
            icon={<Printer aria-hidden className="size-4" />}
            onClick={() => {
              setImpression(true)
              void stockApi.etiquettes(selection).finally(() => {
                setImpression(false)
              })
            }}
          >
            Imprimer les étiquettes
          </Button>
          <Button
            size="sm"
            variant="ghost"
            onClick={() => {
              setSelection([])
            }}
          >
            Vider la sélection
          </Button>
        </div>
      ) : null}
      <Card>
        <DataTable
          legende="Composants du laboratoire"
          colonnes={colonnes}
          lignes={composants.data?.data}
          cleLigne={(c) => c.id}
          chargement={composants.isPending}
          vide={{ titre: 'Aucun composant', icone: <Boxes aria-hidden className="size-7" /> }}
        />
      </Card>
      {composants.data && composants.data.meta.last_page > 1 ? <Pagination meta={composants.data.meta} onPage={setPage} /> : null}

      {scanner ? (
        <Suspense fallback={null}>
          <ScannerEtiquette
            onLu={(identifiant) => {
              setScanner(false)
              setEtiquette(identifiant)
              setFiche({ identifiant })
            }}
            onClose={() => {
              setScanner(false)
            }}
          />
        </Suspense>
      ) : null}
      {fiche ? (
        <FicheComposantModal
          cible={fiche}
          onClose={() => {
            setFiche(null)
          }}
        />
      ) : null}
      {action?.type === 'ajout' ? (
        <AjoutComposants
          onClose={() => {
            setAction(null)
          }}
        />
      ) : null}
      {action?.type === 'import' ? (
        <ImportComposants
          onClose={() => {
            setAction(null)
          }}
        />
      ) : null}
      {action?.type === 'deplacer' ? (
        <Deplacement
          composant={action.composant}
          onClose={() => {
            setAction(null)
          }}
        />
      ) : null}
      {action && (action.type === 'hors-service' || action.type === 'retirer') ? (
        <MotifModal
          title={`${action.type === 'retirer' ? 'Retirer du stock' : 'Mettre hors service'} : ${action.composant.identifiant}`}
          label="Motif"
          confirmLabel={action.type === 'retirer' ? 'Retirer' : 'Mettre hors service'}
          loading={mutation.isPending}
          erreur={mutation.error}
          onConfirm={(motif) => {
            mutation.mutate(() => (action.type === 'retirer' ? stockApi.retirer(action.composant.id, motif) : stockApi.horsService(action.composant.id, motif)))
          }}
          onClose={() => {
            setAction(null)
          }}
        />
      ) : null}
    </div>
  )
}

function AjoutComposants({ onClose }: { onClose: () => void }) {
  const { modeles, emplacements } = useReferencesStock()
  const [v, setV] = useState({ modele_id: '', emplacement_id: '', quantite: '1', identifiant: '', origine: 'INVENTAIRE', date_acquisition: '' })
  const [tente, setTente] = useState(false)
  const mutation = useStockMutation(onClose)
  const valide = v.modele_id && v.emplacement_id && Number(v.quantite) >= 1
  return (
    <Modal
      open
      title="Enregistrer des composants"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={mutation.isPending}
            icon={<PackagePlus aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (valide)
                mutation.mutate(() =>
                  stockApi.enregistrerComposants({
                    modele_id: v.modele_id,
                    emplacement_id: v.emplacement_id,
                    quantite: Number(v.quantite),
                    origine: v.origine,
                    ...(v.identifiant ? { identifiant: v.identifiant } : {}),
                    ...(v.date_acquisition ? { date_acquisition: v.date_acquisition } : {}),
                  }),
                )
            }}
          >
            Enregistrer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <Select
          id="ajout-modele"
          label="Modèle (suivi à l'unité)"
          placeholder="Choisir"
          options={modeles.filter((m) => m.mode_suivi.code === 'UNITAIRE').map((m) => ({ value: m.id, label: m.designation }))}
          value={v.modele_id}
          onChange={(e) => {
            setV({ ...v, modele_id: e.target.value })
          }}
          error={tente && !v.modele_id ? 'Choisissez le modèle.' : undefined}
        />
        <Select
          id="ajout-emplacement"
          label="Emplacement"
          placeholder="Choisir"
          options={emplacements}
          value={v.emplacement_id}
          onChange={(e) => {
            setV({ ...v, emplacement_id: e.target.value })
          }}
          error={tente && !v.emplacement_id ? 'Choisissez l’emplacement.' : undefined}
        />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input
            placeholder="ex. 5"
            id="ajout-quantite"
            type="number"
            min={1}
            max={200}
            label="Nombre d'exemplaires"
            value={v.quantite}
            onChange={(e) => {
              setV({ ...v, quantite: e.target.value })
            }}
          />
          <Select
            id="ajout-origine"
            label="Origine"
            options={ORIGINES}
            value={v.origine}
            onChange={(e) => {
              setV({ ...v, origine: e.target.value })
            }}
          />
        </div>
        {v.quantite === '1' ? (
          <Input
            placeholder="Laissez vide pour en générer un"
            id="ajout-identifiant"
            label="Identifiant (facultatif)"
            hint="Laissez vide pour en générer un."
            value={v.identifiant}
            onChange={(e) => {
              setV({ ...v, identifiant: e.target.value })
            }}
          />
        ) : null}
        <Input
          id="ajout-date"
          type="date"
          label="Date d'acquisition (facultative)"
          value={v.date_acquisition}
          onChange={(e) => {
            setV({ ...v, date_acquisition: e.target.value })
          }}
        />
      </div>
    </Modal>
  )
}

function ImportComposants({ onClose }: { onClose: () => void }) {
  const [fichier, setFichier] = useState<File | null>(null)
  const mutation = useStockMutation(onClose)
  return (
    <Modal
      open
      title="Importer des composants"
      onClose={onClose}
      footer={
        <>
          <Button variant="ghost" icon={<FileDown aria-hidden className="size-4" />} onClick={() => void stockApi.modeleImport()}>
            Télécharger le modèle
          </Button>
          <Button
            loading={mutation.isPending}
            disabled={!fichier}
            icon={<FileUp aria-hidden className="size-4" />}
            onClick={() => {
              if (fichier) mutation.mutate(() => stockApi.importer(fichier))
            }}
          >
            Importer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <p className="text-sm text-fg-muted">
          Colonnes : référence (ou désignation) du modèle, emplacement, identifiant (facultatif), origine, date d'acquisition. L'import est refusé en entier si une ligne est invalide.
        </p>
        <FileDropzone accept=".csv,.xlsx" label="Glissez le fichier CSV ou Excel ici" hint="1 000 lignes au plus." fichier={fichier} onFichier={setFichier} />
      </div>
    </Modal>
  )
}

function Deplacement({ composant, onClose }: { composant: Composant; onClose: () => void }) {
  const { emplacements } = useReferencesStock()
  const [destination, setDestination] = useState('')
  const mutation = useStockMutation(onClose)
  return (
    <Modal
      open
      title={`Déplacer ${composant.identifiant}`}
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          disabled={!destination}
          icon={<ArrowRightLeft aria-hidden className="size-4" />}
          onClick={() => {
            mutation.mutate(() => stockApi.deplacer(composant.id, destination))
          }}
        >
          Déplacer
        </Button>
      }
    >
      <Select
        id="deplacement-destination"
        label="Nouvel emplacement"
        placeholder="Choisir"
        options={emplacements.filter((e) => e.value !== composant.emplacement?.id)}
        value={destination}
        onChange={(e) => {
          setDestination(e.target.value)
        }}
      />
    </Modal>
  )
}

/** Fiche d'un composant (ouverte depuis la liste ou la lecture d'une étiquette) avec son historique d'affectations. */
function FicheComposantModal({ cible, onClose }: { cible: { id?: string; identifiant?: string }; onClose: () => void }) {
  const fiche = useQuery({
    queryKey: ['stock', 'fiche', cible.id ?? cible.identifiant],
    queryFn: () => (cible.id ? stockApi.fiche(cible.id) : stockApi.parIdentifiant(cible.identifiant ?? '')),
    retry: false,
  })
  return (
    <Modal open size="lg" title={fiche.data ? `${fiche.data.modele.designation} · ${fiche.data.identifiant}` : 'Fiche du composant'} onClose={onClose}>
      {fiche.isPending ? (
        <ChargementPage compact />
      ) : fiche.isError ? (
        <Alert tone="danger">{messageErreur(fiche.error)}</Alert>
      ) : (
        <div className="flex flex-col gap-4 text-sm">
          <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            {(
              [
                ['État', fiche.data.etat.libelle],
                ['Emplacement', fiche.data.emplacement ? `${fiche.data.emplacement.laboratoire} · ${fiche.data.emplacement.nom}` : NON_RENSEIGNE],
                ['Catégorie', fiche.data.modele.categorie],
                ['Origine', `${fiche.data.origine.libelle} · ${fiche.data.propriete.libelle}`],
                ['Acquisition', fiche.data.date_acquisition ?? NON_RENSEIGNE],
                ['Étiquette imprimée', `${fiche.data.impressions_etiquette} fois`],
              ] as const
            ).map(([t, v]) => (
              <div key={t}>
                <dt className="text-xs font-bold text-info">{t}</dt>
                <dd className="text-fg">{v}</dd>
              </div>
            ))}
          </dl>
          <div>
            <h3 className="mb-2 font-extrabold text-fg">Historique des affectations</h3>
            {fiche.data.historique.length ? (
              <ul className="flex flex-col divide-y divide-border rounded-xl border border-border">
                {fiche.data.historique.map((h, i) => (
                  <li key={i} className="flex flex-wrap justify-between gap-2 px-3 py-2">
                    <span>
                      <strong className="text-fg">{h.projet}</strong> <span className="text-fg-subtle">· équipe {h.equipe}</span>
                    </span>
                    <span className="text-xs text-fg-subtle">
                      {formatDateHeure(h.remis_le)} → {h.restitue_le ? formatDateHeure(h.restitue_le) : 'en cours'}
                    </span>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-fg-muted">Jamais remis à un projet.</p>
            )}
          </div>
        </div>
      )}
    </Modal>
  )
}
