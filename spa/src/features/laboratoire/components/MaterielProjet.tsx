import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Boxes, History, FlaskConical, PackageCheck, PackageSearch, PackageX, Search, TriangleAlert } from 'lucide-react'
import { Alert, Badge, Button, Card, CardBody, CardHeader, EmptyState, Input, SearchInput, Select, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { MotifModal } from '@/features/suivi/components/MotifModal'
import { formatDate, formatDateHeure } from '@/lib/format'
import { materielApi, remisesApi, stockApi } from '../api'
import { BonRemiseDetail } from './BonRemiseDetail'

const EXPLORATION = ['AFFECTE', 'EXPLORATION_STOCK']

interface ProjetMateriel {
  id: string
  statut: { code: string }
  permissions: { piloter: boolean; contribuer: boolean; diriger: boolean }
}

/** Matériel d'un projet : laboratoire, exploration du stock et réservations, bons de remise, composants remis. */
export function MaterielProjet({ projet }: { projet: ProjetMateriel }) {
  const toast = useToast()
  const client = useQueryClient()
  const materiel = useQuery({ queryKey: ['materiel', projet.id], queryFn: () => materielApi.projet(projet.id) })
  const bons = useQuery({ queryKey: ['remises', 'projet', projet.id], queryFn: () => remisesApi.lister({ par_page: 20 }), enabled: projet.permissions.contribuer })
  const [motif, setMotif] = useState<'aucun' | { annuler: string } | { defaut: string; designation: string } | null>(null)
  const rafraichir = (message: string) => {
    toast.show(message, 'success')
    for (const cle of ['materiel', 'projet', 'stock-disponible', 'remises', 'listes-achat']) void client.invalidateQueries({ queryKey: [cle] })
    setMotif(null)
  }
  const action = useMutation({
    mutationFn: (f: () => Promise<{ message: string }>) => f(),
    onSuccess: (r) => {
      rafraichir(r.message)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const m = materiel.data
  const exploration = EXPLORATION.includes(projet.statut.code)
  const bonsProjet = (bons.data?.data ?? []).filter((b) => b.projet.id === projet.id)

  if (materiel.isPending) return <ChargementPage compact label="Chargement du matériel…" />
  if (materiel.isError) return <ErreurRequete compact erreur={materiel.error} onRessayer={() => void materiel.refetch()} />

  return (
    <div className="flex flex-col gap-5">
      <Card>
        <CardHeader title="Laboratoire du projet" icon={<FlaskConical aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          {projet.permissions.diriger ? (
            <AffectationLaboratoire projetId={projet.id} actuel={m?.laboratoire?.id ?? ''} />
          ) : m?.laboratoire ? (
            <p className="text-sm text-fg">{m.laboratoire.nom}</p>
          ) : (
            <Alert tone="info">Le chef de département n'a pas encore rattaché le projet à un laboratoire : les réservations ouvriront ensuite.</Alert>
          )}
        </CardBody>
      </Card>

      {projet.permissions.contribuer && exploration && m?.laboratoire ? <ExplorationStock projetId={projet.id} /> : null}

      <Card>
        <CardHeader
          title="Réservations actives"
          description="Matériel du stock retenu pour l'équipe, et achats reçus en attente de remise."
          icon={<PackageSearch aria-hidden className="size-4 text-forest" />}
        />
        <CardBody>
          {m?.reservations.length ? (
            <ul className="flex flex-col divide-y divide-border">
              {m.reservations.map((r) => (
                <li key={r.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{r.designation}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {r.identifiant ?? `${r.quantite} unité${r.quantite > 1 ? 's' : ''}`} · {r.origine === 'Achat' ? 'acheté pour le projet' : `réservé par ${r.etudiant}`}
                      {exploration ? ` · expire le ${formatDate(r.expire_le)}` : ''}
                    </span>
                  </span>
                  <Badge tone={r.origine === 'Achat' ? 'info' : 'primary'}>{r.origine}</Badge>
                  {r.annulable && r.origine === 'Stock' ? (
                    <Button
                      size="sm"
                      variant="ghost"
                      icon={<PackageX aria-hidden className="size-4" />}
                      onClick={() => {
                        setMotif({ annuler: r.id })
                      }}
                    >
                      Annuler
                    </Button>
                  ) : null}
                </li>
              ))}
            </ul>
          ) : (
            <EmptyState icon={<PackageSearch aria-hidden className="size-6" />} title="Aucune réservation active" />
          )}
          {projet.permissions.piloter && exploration ? (
            <div className="mt-4 flex flex-wrap justify-end gap-2">
              <Button
                variant="secondary"
                onClick={() => {
                  setMotif('aucun')
                }}
              >
                Aucun achat nécessaire
              </Button>
              <Button
                loading={action.isPending}
                onClick={() => {
                  action.mutate(() => materielApi.finExploration(projet.id))
                }}
              >
                Terminer l'exploration et rédiger la liste d'achat
              </Button>
            </div>
          ) : null}
        </CardBody>
      </Card>

      {bonsProjet.map((b) => (
        <Card key={b.id}>
          <CardHeader title="Bon de remise" icon={<PackageCheck aria-hidden className="size-4 text-forest" />} />
          <CardBody>
            <BonRemiseDetail bon={b} />
          </CardBody>
        </Card>
      ))}

      <Card>
        <CardHeader title="Matériel remis à l'équipe" icon={<Boxes aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          {m?.remis.length ? (
            <ul className="flex flex-col divide-y divide-border">
              {m.remis.map((a) => (
                <li key={a.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{a.designation}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {a.identifiant} · {a.propriete} · remis le {formatDateHeure(a.remis_le)}
                      {a.restitue_le ? ` · restitué le ${formatDateHeure(a.restitue_le)}` : ''}
                    </span>
                  </span>
                  <Badge tone={a.en_cours ? 'violet' : 'neutral'}>{a.en_cours ? 'Avec l’équipe' : 'Restitué'}</Badge>
                  {a.en_cours && projet.permissions.contribuer ? (
                    <Button
                      size="sm"
                      variant="ghost"
                      icon={<TriangleAlert aria-hidden className="size-4" />}
                      onClick={() => {
                        setMotif({ defaut: a.composant_id, designation: a.designation })
                      }}
                    >
                      Signaler un défaut
                    </Button>
                  ) : null}
                </li>
              ))}
            </ul>
          ) : (
            <EmptyState icon={<Boxes aria-hidden className="size-6" />} title="Aucun composant remis" />
          )}
        </CardBody>
      </Card>

      {motif === 'aucun' ? (
        <MotifModal
          title="Aucun achat nécessaire"
          label="Pourquoi le stock réservé suffit-il ?"
          confirmLabel="Déclarer"
          danger={false}
          minimum={5}
          loading={action.isPending}
          erreur={action.error}
          onConfirm={(t) => {
            action.mutate(() => materielApi.aucunAchat(projet.id, t))
          }}
          onClose={() => {
            setMotif(null)
          }}
        />
      ) : motif && 'annuler' in motif ? (
        <MotifModal
          title="Annuler la réservation"
          label="Motif (facultatif)"
          confirmLabel="Annuler la réservation"
          minimum={0}
          loading={action.isPending}
          erreur={action.error}
          onConfirm={(t) => {
            action.mutate(() => materielApi.annuler(motif.annuler, t || undefined))
          }}
          onClose={() => {
            setMotif(null)
          }}
        />
      ) : motif && 'defaut' in motif ? (
        <MotifModal
          title={`Signaler un défaut sur ${motif.designation}`}
          label="Décrivez le problème"
          confirmLabel="Signaler au laboratoire"
          danger={false}
          minimum={10}
          loading={action.isPending}
          erreur={action.error}
          onConfirm={(t) => {
            action.mutate(() => stockApi.signalerDefaut(motif.defaut, t))
          }}
          onClose={() => {
            setMotif(null)
          }}
        />
      ) : null}
    </div>
  )
}

function AffectationLaboratoire({ projetId, actuel }: { projetId: string; actuel: string }) {
  const toast = useToast()
  const client = useQueryClient()
  const laboratoires = useQuery({ queryKey: ['references', 'laboratoires'], queryFn: () => stockApi.laboratoires() })
  const [choix, setChoix] = useState(actuel)
  const affectation = useMutation({
    mutationFn: () => materielApi.affecterLaboratoire(projetId, choix),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['materiel'] })
      void client.invalidateQueries({ queryKey: ['projet'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  return (
    <div className="flex flex-wrap items-end gap-3">
      <div className="min-w-64 flex-1">
        <Select
          id="projet-laboratoire"
          label="Laboratoire"
          placeholder="Choisir un laboratoire"
          options={(laboratoires.data ?? []).map((l) => ({ value: l.id, label: l.libelle }))}
          value={choix}
          onChange={(e) => {
            setChoix(e.target.value)
          }}
        />
      </div>
      <Button
        disabled={!choix || choix === actuel}
        loading={affectation.isPending}
        icon={<FlaskConical aria-hidden className="size-4" />}
        onClick={() => {
          affectation.mutate()
        }}
      >
        Rattacher
      </Button>
    </div>
  )
}

function ExplorationStock({ projetId }: { projetId: string }) {
  const toast = useToast()
  const client = useQueryClient()
  const [q, setQ] = useState('')
  const [quantites, setQuantites] = useState<Record<string, string>>({})
  const stock = useQuery({ queryKey: ['stock-disponible', projetId, q], queryFn: () => stockApi.disponible(projetId, q) })
  const reservation = useMutation({
    mutationFn: (v: { composant_id?: string; lot_id?: string; quantite: number }) => materielApi.reserver(projetId, v),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      for (const cle of ['materiel', 'projet', 'stock-disponible']) void client.invalidateQueries({ queryKey: [cle] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const composants = stock.data?.data.composants ?? []
  const lots = stock.data?.data.lots ?? []
  const similaire = useQuery({ queryKey: ['stock-disponible', projetId, 'similaire'], queryFn: () => stockApi.similaire(projetId) })

  return (
    <>
      {similaire.data?.length ? (
        <Card>
          <CardHeader
            title="Utilisé par des projets comparables"
            description="Matériel remis aux projets antérieurs proches du vôtre (mots clés, projet repris) : une piste avant d'acheter."
            icon={<History aria-hidden className="size-4 text-forest" />}
          />
          <CardBody>
            <ul className="flex flex-col divide-y divide-border">
              {similaire.data.map((m) => (
                <li key={m.modele_id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{m.designation}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {m.reference ? `${m.reference} · ` : ''}utilisé par {m.projets} projet(s)
                    </span>
                  </span>
                  <Badge tone={m.disponible > 0 ? 'success' : 'neutral'}>{m.disponible > 0 ? `${m.disponible} disponible(s)` : 'Indisponible au laboratoire'}</Badge>
                  {m.disponible > 0 ? (
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => {
                        setQ(m.designation)
                      }}
                    >
                      Voir dans le stock
                    </Button>
                  ) : null}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      ) : null}
      <Card>
        <CardHeader
          title={`Stock disponible${stock.data?.meta.laboratoire ? ` · ${stock.data.meta.laboratoire}` : ''}`}
          description="Réservez ce dont l'équipe a besoin avant d'envisager un achat."
          icon={<Search aria-hidden className="size-4 text-forest" />}
        />
        <CardBody>
          <div className="mb-4">
            <SearchInput value={q} onChange={setQ} placeholder="Désignation ou référence" label="Rechercher dans le stock" />
          </div>
          {stock.isPending ? (
            <ChargementPage compact label="Chargement…" />
          ) : stock.isError ? (
            <ErreurRequete compact erreur={stock.error} onRessayer={() => void stock.refetch()} />
          ) : composants.length + lots.length === 0 ? (
            <EmptyState icon={<Boxes aria-hidden className="size-6" />} title="Rien de disponible pour cette recherche" />
          ) : (
            <ul className="flex flex-col divide-y divide-border">
              {lots.map((l) => (
                <li key={l.id} className="flex flex-wrap items-end gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{l.modele.designation}</strong>
                    <span className="block text-xs text-fg-subtle">
                      Lot · {l.quantite_disponible} disponible(s) · {l.emplacement.nom}
                    </span>
                  </span>
                  <div className="w-24">
                    <Input
                      placeholder="ex. 10"
                      id={`qte-${l.id}`}
                      type="number"
                      min={1}
                      max={l.quantite_disponible}
                      label="Quantité"
                      value={quantites[l.id] ?? '1'}
                      onChange={(e) => {
                        setQuantites((x) => ({ ...x, [l.id]: e.target.value }))
                      }}
                    />
                  </div>
                  <Button
                    size="sm"
                    loading={reservation.isPending}
                    onClick={() => {
                      reservation.mutate({ lot_id: l.id, quantite: Number(quantites[l.id] ?? '1') })
                    }}
                  >
                    Réserver
                  </Button>
                </li>
              ))}
              {composants.map((c) => (
                <li key={c.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{c.modele.designation}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {c.identifiant} · {c.emplacement?.nom}
                    </span>
                  </span>
                  <Button
                    size="sm"
                    loading={reservation.isPending}
                    onClick={() => {
                      reservation.mutate({ composant_id: c.id, quantite: 1 })
                    }}
                  >
                    Réserver
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </CardBody>
      </Card>
    </>
  )
}
