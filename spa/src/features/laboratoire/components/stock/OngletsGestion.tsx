import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ClipboardCheck, ClipboardList, MapPin, Plus, TriangleAlert, Wrench } from 'lucide-react'
import { Alert, Badge, Button, Card, CardBody, DataTable, EmptyState, Input, Modal, Select, Tabs, Textarea, type Colonne, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { laboApi, stockApi } from '../../api'
import { TYPES_EMPLACEMENT } from '../../statut'
import type { Defaut, Emplacement, Inventaire } from '../../types'
import { useStockMutation } from './useStockMutation'

export function OngletEmplacements() {
  const emplacements = useQuery({ queryKey: ['stock', 'emplacements'], queryFn: () => stockApi.emplacements() })
  const [ajout, setAjout] = useState(false)
  const colonnes: Colonne<Emplacement>[] = [
    { cle: 'nom', titre: 'Emplacement', rendu: (e) => <strong className="text-fg">{e.nom}</strong> },
    { cle: 'type', titre: 'Type', rendu: (e) => e.type.libelle },
    { cle: 'labo', titre: 'Laboratoire', rendu: (e) => e.laboratoire.nom },
    { cle: 'composants', titre: 'Composants', className: 'text-right', rendu: (e) => e.composants },
  ]
  return (
    <div className="flex flex-col gap-4">
      <div className="flex justify-end">
        <Button
          icon={<Plus aria-hidden className="size-4" />}
          onClick={() => {
            setAjout(true)
          }}
        >
          Ajouter un emplacement
        </Button>
      </div>
      <Card>
        <DataTable
          legende="Emplacements"
          colonnes={colonnes}
          lignes={emplacements.data}
          cleLigne={(e) => e.id}
          chargement={emplacements.isPending}
          vide={{ titre: 'Aucun emplacement', icone: <MapPin aria-hidden className="size-7" /> }}
        />
      </Card>
      {ajout ? (
        <AjoutEmplacement
          onClose={() => {
            setAjout(false)
          }}
        />
      ) : null}
    </div>
  )
}

function AjoutEmplacement({ onClose }: { onClose: () => void }) {
  const laboratoires = useQuery({ queryKey: ['references', 'laboratoires'], queryFn: () => stockApi.laboratoires() })
  const [v, setV] = useState({ laboratoire_id: '', nom: '', type: 'STOCK_COURANT', description: '' })
  const mutation = useStockMutation(onClose)
  return (
    <Modal
      open
      title="Ajouter un emplacement"
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          disabled={!v.laboratoire_id || v.nom.trim().length < 2}
          onClick={() => {
            mutation.mutate(() => stockApi.creerEmplacement(v))
          }}
        >
          Enregistrer
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <Select
          id="emplacement-labo"
          label="Laboratoire"
          placeholder="Choisir"
          options={(laboratoires.data ?? []).map((l) => ({ value: l.id, label: l.libelle }))}
          value={v.laboratoire_id}
          onChange={(e) => {
            setV({ ...v, laboratoire_id: e.target.value })
          }}
        />
        <Input
          id="emplacement-nom"
          label="Nom"
          placeholder="Armoire A"
          value={v.nom}
          onChange={(e) => {
            setV({ ...v, nom: e.target.value })
          }}
        />
        <Select
          id="emplacement-type"
          label="Type"
          options={TYPES_EMPLACEMENT}
          value={v.type}
          onChange={(e) => {
            setV({ ...v, type: e.target.value })
          }}
        />
        <Textarea
          placeholder="ex. Armoire de gauche, étagère 2"
          id="emplacement-description"
          label="Description (facultative)"
          value={v.description}
          onChange={(e) => {
            setV({ ...v, description: e.target.value })
          }}
        />
      </div>
    </Modal>
  )
}

export function OngletInventaires() {
  const inventaires = useQuery({ queryKey: ['inventaires'], queryFn: () => laboApi.inventaires() })
  const laboratoires = useQuery({ queryKey: ['references', 'laboratoires'], queryFn: () => stockApi.laboratoires() })
  const [labo, setLabo] = useState('')
  const [ouvert, setOuvert] = useState<Inventaire | null>(null)
  const demarrage = useStockMutation()
  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="min-w-64">
          <Select
            id="inventaire-labo"
            label="Laboratoire"
            placeholder="Choisir"
            options={(laboratoires.data ?? []).map((l) => ({ value: l.id, label: l.libelle }))}
            value={labo}
            onChange={(e) => {
              setLabo(e.target.value)
            }}
          />
        </div>
        <Button
          disabled={!labo}
          loading={demarrage.isPending}
          icon={<ClipboardList aria-hidden className="size-4" />}
          onClick={() => {
            demarrage.mutate(() => laboApi.demarrer(labo))
          }}
        >
          Démarrer un inventaire physique
        </Button>
      </div>
      {inventaires.isPending ? (
        <ChargementPage compact label="Chargement…" />
      ) : inventaires.isError ? (
        <ErreurRequete compact erreur={inventaires.error} onRessayer={() => void inventaires.refetch()} />
      ) : !inventaires.data.length ? (
        <Card>
          <EmptyState
            icon={<ClipboardList aria-hidden className="size-6" />}
            title="Aucun inventaire"
            description="Un inventaire liste tous les composants et lots du laboratoire ; chaque ligne est comptée (0 si absente) avant la clôture."
          />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {inventaires.data.map((i) => (
                <li key={i.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{i.laboratoire.nom}</strong>
                    <span className="block text-xs text-fg-subtle">
                      Démarré le {formatDateHeure(i.date)}
                      {i.responsable ? ` par ${i.responsable}` : ''} · {i.comptees}/{i.lignes} lignes comptées
                      {i.statut.code === 'TERMINE' ? ` · ${i.ecarts} écart(s) régularisé(s)` : ''}
                    </span>
                  </span>
                  <Badge tone={i.statut.code === 'EN_COURS' ? 'info' : 'success'}>{i.statut.libelle}</Badge>
                  <Button
                    size="sm"
                    variant="secondary"
                    onClick={() => {
                      setOuvert(i)
                    }}
                  >
                    {i.statut.code === 'EN_COURS' ? 'Compter' : 'Consulter'}
                  </Button>
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {ouvert ? (
        <ComptageModal
          inventaire={ouvert}
          onClose={() => {
            setOuvert(null)
          }}
        />
      ) : null}
    </div>
  )
}

function ComptageModal({ inventaire, onClose }: { inventaire: Inventaire; onClose: () => void }) {
  const detail = useQuery({ queryKey: ['inventaires', inventaire.id], queryFn: () => laboApi.inventaire(inventaire.id) })
  const [saisies, setSaisies] = useState<Record<string, string>>({})
  const [filtre, setFiltre] = useState<'tous' | 'a_compter'>('tous')
  const comptage = useStockMutation()
  const cloture = useStockMutation(onClose)
  const enCours = detail.data?.statut.code === 'EN_COURS'
  const lignes = (detail.data?.lignes ?? []).filter((l) => filtre === 'tous' || l.quantite_reelle === null)
  const enregistrer = (id: string, valeur: string) => {
    comptage.mutate(() => laboApi.compter(inventaire.id, id, valeur === '' ? null : Number(valeur)))
  }
  return (
    <Modal
      open
      size="xl"
      title={`Inventaire physique : ${inventaire.laboratoire.nom}`}
      onClose={onClose}
      footer={
        enCours ? (
          <Button
            loading={cloture.isPending}
            icon={<ClipboardCheck aria-hidden className="size-4" />}
            onClick={() => {
              cloture.mutate(() => laboApi.cloturer(inventaire.id))
            }}
          >
            Clôturer et régulariser
          </Button>
        ) : undefined
      }
    >
      <div className="flex flex-col gap-3">
        {cloture.isError ? <Alert tone="danger">{messageErreur(cloture.error)}</Alert> : null}
        <p className="text-sm text-fg-muted">Laissez vide une ligne pas encore comptée ; saisissez 0 pour un élément absent. Les absents sortent du stock à la clôture et les lots sont recalés.</p>
        <Tabs<'tous' | 'a_compter'>
          label="Filtre"
          actif={filtre}
          onChange={setFiltre}
          onglets={[
            { cle: 'tous', libelle: 'Toutes les lignes' },
            { cle: 'a_compter', libelle: 'Restant à compter' },
          ]}
        />
        {detail.isPending ? (
          <ChargementPage compact label="Chargement…" />
        ) : detail.isError ? (
          <ErreurRequete compact erreur={detail.error} onRessayer={() => void detail.refetch()} />
        ) : (
          <div className="max-h-[55vh] overflow-y-auto">
            <table className="w-full text-left text-sm">
              <caption className="sr-only">Lignes de l'inventaire</caption>
              <thead className="sticky top-0 bg-surface text-xs text-fg-subtle uppercase">
                <tr>
                  <th className="py-2 pr-3">Élément</th>
                  <th className="py-2 pr-3">Emplacement</th>
                  <th className="py-2 pr-3 text-right">Théorique</th>
                  <th className="py-2 pr-3">Compté</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {lignes.map((l) => (
                  <tr key={l.id}>
                    <td className="py-2 pr-3">
                      <strong className="text-fg">{l.designation}</strong>
                      <span className="block text-xs text-fg-subtle">{l.identifiant ?? 'Lot'}</span>
                    </td>
                    <td className="py-2 pr-3">{l.emplacement}</td>
                    <td className="py-2 pr-3 text-right">{l.quantite_theorique}</td>
                    <td className="py-2 pr-3">
                      {enCours ? (
                        <input
                          type="number"
                          min={0}
                          max={l.type === 'Composant' ? 1 : undefined}
                          aria-label={`Quantité comptée (${l.designation}${l.identifiant ? ` ${l.identifiant}` : ''})`}
                          className="h-9 w-24 rounded-lg border border-border bg-surface px-2"
                          value={saisies[l.id] ?? (l.quantite_reelle === null ? '' : String(l.quantite_reelle))}
                          onChange={(e) => {
                            setSaisies((s) => ({ ...s, [l.id]: e.target.value }))
                          }}
                          onBlur={(e) => {
                            const avant = l.quantite_reelle === null ? '' : String(l.quantite_reelle)
                            if (e.target.value !== avant) enregistrer(l.id, e.target.value)
                          }}
                        />
                      ) : (
                        <span className="inline-flex items-center gap-2">
                          {l.quantite_reelle}
                          {l.regularise ? <Badge tone="warning">Écart régularisé</Badge> : null}
                        </span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </Modal>
  )
}

export function OngletDefauts() {
  const [statut, setStatut] = useState<'OUVERT' | 'TRAITE'>('OUVERT')
  const defauts = useQuery({ queryKey: ['defauts', statut], queryFn: () => laboApi.defauts(statut) })
  const [cible, setCible] = useState<Defaut | null>(null)
  return (
    <div className="flex flex-col gap-4">
      <Tabs<'OUVERT' | 'TRAITE'>
        label="Statut"
        actif={statut}
        onChange={setStatut}
        onglets={[
          { cle: 'OUVERT', libelle: 'À traiter' },
          { cle: 'TRAITE', libelle: 'Traités' },
        ]}
      />
      {defauts.isPending ? (
        <ChargementPage compact label="Chargement…" />
      ) : defauts.isError ? (
        <ErreurRequete compact erreur={defauts.error} onRessayer={() => void defauts.refetch()} />
      ) : !defauts.data.length ? (
        <Card>
          <EmptyState icon={<TriangleAlert aria-hidden className="size-6" />} title={statut === 'OUVERT' ? 'Aucun défaut à traiter' : 'Aucun défaut traité'} />
        </Card>
      ) : (
        <Card>
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {defauts.data.map((d) => (
                <li key={d.id} className="flex flex-wrap items-start gap-3 py-3 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">
                      {d.composant.designation} · {d.composant.identifiant}
                    </strong>
                    <span className="block text-xs text-fg-subtle">
                      {d.etudiant}
                      {d.projet ? ` · ${d.projet}` : ''} · {formatDateHeure(d.date)}
                    </span>
                    <span className="block text-fg">{d.description}</span>
                    {d.decision ? (
                      <span className="block text-xs text-fg-muted">
                        {d.decision}
                        {d.commentaire ? ` : ${d.commentaire}` : ''}
                      </span>
                    ) : null}
                  </span>
                  {d.statut.code === 'OUVERT' ? (
                    <Button
                      size="sm"
                      icon={<Wrench aria-hidden className="size-4" />}
                      onClick={() => {
                        setCible(d)
                      }}
                    >
                      Traiter
                    </Button>
                  ) : (
                    <Badge tone="success">Traité</Badge>
                  )}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}
      {cible ? (
        <DecisionDefaut
          defaut={cible}
          onClose={() => {
            setCible(null)
          }}
        />
      ) : null}
    </div>
  )
}

function DecisionDefaut({ defaut, onClose }: { defaut: Defaut; onClose: () => void }) {
  const [decision, setDecision] = useState('REMIS_EN_SERVICE')
  const [commentaire, setCommentaire] = useState('')
  const mutation = useStockMutation(onClose)
  return (
    <Modal
      open
      title={`Traiter le défaut de ${defaut.composant.identifiant}`}
      onClose={onClose}
      footer={
        <Button
          loading={mutation.isPending}
          onClick={() => {
            mutation.mutate(() => laboApi.deciderDefaut(defaut.id, decision, commentaire.trim()))
          }}
        >
          Enregistrer
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {mutation.isError ? <Alert tone="danger">{messageErreur(mutation.error)}</Alert> : null}
        <p className="text-sm text-fg">{defaut.description}</p>
        <Select
          id="defaut-decision"
          label="Décision"
          options={[
            { value: 'REMIS_EN_SERVICE', label: 'Réparé : reste avec l’équipe' },
            { value: 'HORS_SERVICE', label: 'Hors service : retiré à l’équipe' },
          ]}
          value={decision}
          onChange={(e) => {
            setDecision(e.target.value)
          }}
        />
        <Textarea
          placeholder="ex. Port USB remplacé"
          id="defaut-commentaire"
          label="Commentaire"
          value={commentaire}
          onChange={(e) => {
            setCommentaire(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}
