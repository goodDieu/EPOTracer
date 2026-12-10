import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Boxes, BookMarked, ClipboardList, FileCheck2, Layers, MapPin, PackageCheck, PackageOpen, RotateCcw, Truck, TriangleAlert, Undo2 } from 'lucide-react'
import { Link } from 'react-router'
import {
  Alert,
  Badge,
  Button,
  Card,
  CardBody,
  CardHeader,
  DataTable,
  EmptyState,
  Input,
  Modal,
  PageHeader,
  Pagination,
  Select,
  Spinner,
  Tabs,
  Textarea,
  useToast,
  type Colonne,
  ChargementPage,
  ErreurRequete,
} from '@/components/ui'
import { TON_APPRO } from '@/features/achats/statut'
import type { LigneTransmission, Transmission } from '@/features/achats/types'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure, formatFcfa } from '@/lib/format'
import { useFiltresUrl } from '@/lib/useFiltresUrl'
import { laboApi, materielApi, remisesApi } from '../api'
import { BonRemiseDetail } from '../components/BonRemiseDetail'
import { OngletCatalogue } from '../components/stock/OngletCatalogue'
import { OngletComposants } from '../components/stock/OngletComposants'
import { useReferencesStock } from '../components/stock/useReferencesStock'
import { OngletLots } from '../components/stock/OngletLots'
import { OngletDefauts, OngletEmplacements, OngletInventaires } from '../components/stock/OngletsGestion'
import { DECISIONS_RESTITUTION, ETATS_RESTITUTION } from '../statut'
import type { MaterielEmprunte, ProjetATraiter } from '../types'
import { ExportMenu } from '@/features/rapports/ExportMenu'

type OngletStock = 'composants' | 'lots' | 'catalogue' | 'emplacements' | 'inventaires' | 'defauts'

export function InventairePage() {
  const { filtres, changer } = useFiltresUrl(['onglet'] as const)
  const onglet = (filtres.onglet as OngletStock | '') || 'composants'
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace laboratoire"
        title="Inventaire"
        description="Catalogue, composants suivis à l'unité, consommables par lot, emplacements, inventaires physiques et défauts signalés."
        icon={<Boxes aria-hidden className="size-5" />}
        actions={<ExportMenu type="stock" />}
      />
      <Tabs<OngletStock>
        label="Rubriques du stock"
        actif={onglet}
        onChange={(o) => {
          changer('onglet', o === 'composants' ? '' : o)
        }}
        onglets={[
          { cle: 'composants', libelle: 'Composants', icone: <Boxes aria-hidden className="size-4" /> },
          { cle: 'lots', libelle: 'Consommables', icone: <Layers aria-hidden className="size-4" /> },
          { cle: 'catalogue', libelle: 'Catalogue', icone: <BookMarked aria-hidden className="size-4" /> },
          { cle: 'emplacements', libelle: 'Emplacements', icone: <MapPin aria-hidden className="size-4" /> },
          { cle: 'inventaires', libelle: 'Inventaires physiques', icone: <ClipboardList aria-hidden className="size-4" /> },
          { cle: 'defauts', libelle: 'Défauts', icone: <TriangleAlert aria-hidden className="size-4" /> },
        ]}
      />
      <div role="tabpanel" aria-labelledby={`onglet-${onglet}`}>
        {onglet === 'composants' ? <OngletComposants /> : null}
        {onglet === 'lots' ? <OngletLots /> : null}
        {onglet === 'catalogue' ? <OngletCatalogue /> : null}
        {onglet === 'emplacements' ? <OngletEmplacements /> : null}
        {onglet === 'inventaires' ? <OngletInventaires /> : null}
        {onglet === 'defauts' ? <OngletDefauts /> : null}
      </div>
    </div>
  )
}

export function ApprovisionnementsPage() {
  const { page, changer, filtres } = useFiltresUrl(['etat'] as const)
  const etat = filtres.etat === 'termines' ? 'termines' : 'en_cours'
  const transmissions = useQuery({ queryKey: ['approvisionnements', etat, page], queryFn: () => laboApi.approvisionnements({ etat, page }), placeholderData: keepPreviousData })
  const liste = transmissions.data?.data ?? []
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace laboratoire"
        title="Approvisionnements"
        description="Listes validées par le CSAF : commandez, réceptionnez chaque article au prix réel (il entre en stock, réservé au projet) ou déclarez-le indisponible, puis remettez le rapport."
        icon={<Truck aria-hidden className="size-5" />}
        actions={<ExportMenu type="approvisionnements" />}
      />
      <Tabs<'en_cours' | 'termines'>
        label="État"
        actif={etat}
        onChange={(e) => {
          changer('etat', e === 'en_cours' ? '' : e)
        }}
        onglets={[
          { cle: 'en_cours', libelle: 'En cours' },
          { cle: 'termines', libelle: 'Rapports remis' },
        ]}
      />
      {transmissions.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : transmissions.isError ? (
        <ErreurRequete erreur={transmissions.error} onRessayer={() => void transmissions.refetch()} />
      ) : liste.length === 0 ? (
        <Card>
          <EmptyState icon={<Truck aria-hidden className="size-6" />} title={etat === 'en_cours' ? 'Aucun approvisionnement en cours' : 'Aucun rapport remis'} />
        </Card>
      ) : (
        liste.map((t) => <TransmissionCarte key={t.id} transmission={t} />)
      )}
      {transmissions.data && transmissions.data.meta.last_page > 1 ? (
        <Pagination
          meta={transmissions.data.meta}
          onPage={(n) => {
            changer('page', n)
          }}
        />
      ) : null}
    </div>
  )
}

function TransmissionCarte({ transmission: t }: { transmission: Transmission }) {
  const toast = useToast()
  const client = useQueryClient()
  const [ligne, setLigne] = useState<LigneTransmission | null>(null)
  const [commentaire, setCommentaire] = useState('')
  const rapport = useMutation({
    mutationFn: () => laboApi.rapport(t.id, commentaire.trim()),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['approvisionnements'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const terminees = t.lignes.every((l) => ['RECUE', 'INDISPONIBLE'].includes(l.statut.code))
  const totalReel = t.lignes.reduce((s, l) => s + (l.total_reel ?? 0), 0)
  return (
    <Card>
      <CardHeader
        title={t.projet.titre}
        description={`Équipe ${t.projet.equipe} · liste ${t.liste.type.toLowerCase()} v${t.liste.version} · transmise le ${formatDateHeure(t.date)}${t.agent ? ` par ${t.agent}` : ''}`}
        icon={<Truck aria-hidden className="size-4 text-forest" />}
      />
      <CardBody>
        {t.commentaire ? <Alert tone="info">{t.commentaire}</Alert> : null}
        <ul className="flex flex-col divide-y divide-border">
          {t.lignes.map((l) => (
            <li key={l.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
              <span className="min-w-0 flex-1">
                <strong className="text-fg">{l.designation}</strong>
                <span className="block text-xs text-fg-subtle">
                  {l.quantite_accordee} × {formatFcfa(l.prix_unitaire_estime)} estimés
                  {l.statut.code === 'RECUE' ? ` · reçu ${l.quantite_recue} × ${formatFcfa(l.prix_reel_unitaire)}` : ''}
                  {l.fournisseur ? ` · ${l.fournisseur}` : ''}
                  {l.motif_indisponibilite ? ` · ${l.motif_indisponibilite}` : ''}
                </span>
              </span>
              <Badge tone={TON_APPRO[l.statut.code]}>{l.statut.libelle}</Badge>
              {!t.rapport && ['A_COMMANDER', 'COMMANDEE'].includes(l.statut.code) ? (
                <Button
                  size="sm"
                  variant="secondary"
                  onClick={() => {
                    setLigne(l)
                  }}
                >
                  Mettre à jour
                </Button>
              ) : null}
            </li>
          ))}
        </ul>
        {t.rapport ? (
          <p className="mt-3 text-sm text-fg-muted">
            Rapport remis le {formatDateHeure(t.rapport.date)} · total réel <strong className="text-fg">{formatFcfa(t.rapport.total_reel)}</strong>
          </p>
        ) : terminees ? (
          <div className="mt-4 flex flex-col gap-3">
            <Textarea
              placeholder="ex. Deux articles en rupture chez le fournisseur"
              id={`rapport-${t.id}`}
              label="Commentaire du rapport (facultatif)"
              value={commentaire}
              onChange={(e) => {
                setCommentaire(e.target.value)
              }}
            />
            <div className="flex items-center justify-end gap-3">
              <span className="text-sm text-fg-muted">Total réel : {formatFcfa(totalReel)}</span>
              <Button
                loading={rapport.isPending}
                icon={<FileCheck2 aria-hidden className="size-4" />}
                onClick={() => {
                  rapport.mutate()
                }}
              >
                Remettre le rapport
              </Button>
            </div>
          </div>
        ) : null}
      </CardBody>
      {ligne ? (
        <LigneApproModal
          ligne={ligne}
          onClose={() => {
            setLigne(null)
          }}
        />
      ) : null}
    </Card>
  )
}

function LigneApproModal({ ligne, onClose }: { ligne: LigneTransmission; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const { modeles, emplacements } = useReferencesStock()
  const [statut, setStatut] = useState<'COMMANDEE' | 'RECUE' | 'INDISPONIBLE'>(ligne.statut.code === 'COMMANDEE' ? 'RECUE' : 'COMMANDEE')
  const [v, setV] = useState({
    fournisseur: ligne.fournisseur ?? '',
    quantite_recue: String(ligne.quantite_accordee ?? ''),
    prix_reel_unitaire: String(ligne.prix_unitaire_estime),
    emplacement_id: '',
    modele_id: ligne.modele?.id ?? '',
    motif_indisponibilite: '',
  })
  const envoi = useMutation({
    mutationFn: () =>
      laboApi.ligneAppro(ligne.id, {
        statut,
        fournisseur: v.fournisseur || null,
        ...(statut === 'RECUE'
          ? { quantite_recue: Number(v.quantite_recue), prix_reel_unitaire: Number(v.prix_reel_unitaire), emplacement_id: v.emplacement_id, ...(ligne.modele ? {} : { modele_id: v.modele_id }) }
          : {}),
        ...(statut === 'INDISPONIBLE' ? { motif_indisponibilite: v.motif_indisponibilite } : {}),
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['approvisionnements'] })
      onClose()
    },
  })
  return (
    <Modal
      open
      title={`Approvisionnement : ${ligne.designation}`}
      onClose={onClose}
      footer={
        <Button
          loading={envoi.isPending}
          onClick={() => {
            envoi.mutate()
          }}
        >
          Enregistrer
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <Select
          id="appro-statut"
          label="Étape"
          options={[
            { value: 'COMMANDEE', label: 'Commandé' },
            { value: 'RECUE', label: 'Reçu' },
            { value: 'INDISPONIBLE', label: 'Indisponible' },
          ]}
          value={statut}
          onChange={(e) => {
            setStatut(e.target.value as typeof statut)
          }}
        />
        {statut !== 'INDISPONIBLE' ? (
          <Input
            placeholder="ex. Électro Faso"
            id="appro-fournisseur"
            label="Fournisseur"
            value={v.fournisseur}
            onChange={(e) => {
              setV({ ...v, fournisseur: e.target.value })
            }}
          />
        ) : null}
        {statut === 'RECUE' ? (
          <>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Input
                placeholder="ex. 2"
                id="appro-quantite"
                type="number"
                min={1}
                max={ligne.quantite_accordee ?? undefined}
                label={`Quantité reçue (≤ ${ligne.quantite_accordee})`}
                value={v.quantite_recue}
                onChange={(e) => {
                  setV({ ...v, quantite_recue: e.target.value })
                }}
              />
              <Input
                placeholder="ex. 12500"
                id="appro-prix"
                type="number"
                min={0}
                label="Prix unitaire réel (FCFA)"
                value={v.prix_reel_unitaire}
                onChange={(e) => {
                  setV({ ...v, prix_reel_unitaire: e.target.value })
                }}
              />
            </div>
            {!ligne.modele ? (
              <Select
                id="appro-modele"
                label="Modèle du catalogue"
                hint="Article hors catalogue : choisissez le modèle sous lequel il entre en stock."
                placeholder="Choisir"
                options={modeles.map((m) => ({ value: m.id, label: `${m.designation} (${m.mode_suivi.libelle.toLowerCase()})` }))}
                value={v.modele_id}
                onChange={(e) => {
                  setV({ ...v, modele_id: e.target.value })
                }}
              />
            ) : null}
            <Select
              id="appro-emplacement"
              label="Rangé à l'emplacement"
              placeholder="Choisir"
              options={emplacements}
              value={v.emplacement_id}
              onChange={(e) => {
                setV({ ...v, emplacement_id: e.target.value })
              }}
            />
          </>
        ) : null}
        {statut === 'INDISPONIBLE' ? (
          <Textarea
            placeholder="ex. Rupture chez tous les fournisseurs"
            id="appro-motif"
            label="Pourquoi est-il indisponible ?"
            value={v.motif_indisponibilite}
            onChange={(e) => {
              setV({ ...v, motif_indisponibilite: e.target.value })
            }}
          />
        ) : null}
      </div>
    </Modal>
  )
}

export function RemisesPage() {
  const toast = useToast()
  const client = useQueryClient()
  const projets = useQuery({ queryKey: ['remises', 'a-traiter'], queryFn: () => remisesApi.aTraiter() })
  const [bonOuvert, setBonOuvert] = useState<string | null>(null)
  const [restitution, setRestitution] = useState<ProjetATraiter | null>(null)
  const preparation = useMutation({
    mutationFn: (id: string) => remisesApi.preparer(id),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['remises'] })
      setBonOuvert(r.data.id)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const colonnes: Colonne<ProjetATraiter>[] = [
    {
      cle: 'projet',
      titre: 'Projet',
      rendu: (p) => (
        <Link to={`/projets/${p.id}?onglet=materiel`} className="flex flex-col hover:text-forest">
          <strong className="text-fg">{p.titre}</strong>
          <span className="text-xs text-fg-subtle">Équipe {p.equipe}</span>
        </Link>
      ),
    },
    { cle: 'statut', titre: 'Étape', rendu: (p) => <Badge tone="primary">{p.statut.libelle}</Badge> },
    { cle: 'attente', titre: 'À remettre', className: 'text-right', rendu: (p) => p.a_remettre },
    { cle: 'remis', titre: 'Chez l’équipe', className: 'text-right', rendu: (p) => p.remis },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (p) => (
        <span className="inline-flex flex-wrap justify-end gap-1">
          {p.bon_en_cours ? (
            <Button
              size="sm"
              icon={<PackageOpen aria-hidden className="size-4" />}
              onClick={() => {
                setBonOuvert(p.bon_en_cours)
              }}
            >
              Ouvrir le bon
            </Button>
          ) : p.a_remettre > 0 ? (
            <Button
              size="sm"
              loading={preparation.isPending}
              icon={<PackageCheck aria-hidden className="size-4" />}
              onClick={() => {
                preparation.mutate(p.id)
              }}
            >
              Préparer le bon
            </Button>
          ) : null}
          {p.remis > 0 && !p.restitue ? (
            <Button
              size="sm"
              variant="secondary"
              disabled={!p.passation_confirmee}
              title={p.passation_confirmee ? undefined : 'La fiche de passation doit être confirmée'}
              icon={<Undo2 aria-hidden className="size-4" />}
              onClick={() => {
                setRestitution(p)
              }}
            >
              Restitution
            </Button>
          ) : null}
        </span>
      ),
    },
  ]
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace laboratoire"
        title="Remises et restitutions"
        description="Préparez les bons de remise du matériel réservé ou reçu, vérifiez chaque ligne avec l'équipe, puis réceptionnez le matériel en fin de projet."
        icon={<PackageOpen aria-hidden className="size-5" />}
        actions={<ExportMenu type="reemploi" />}
      />
      <Card>
        <DataTable
          legende="Projets du laboratoire"
          colonnes={colonnes}
          lignes={projets.data}
          cleLigne={(p) => p.id}
          chargement={projets.isPending}
          vide={{ titre: 'Aucun projet prêt pour une remise', icone: <PackageOpen aria-hidden className="size-7" /> }}
        />
      </Card>
      {bonOuvert ? (
        <BonModal
          id={bonOuvert}
          onClose={() => {
            setBonOuvert(null)
          }}
        />
      ) : null}
      {restitution ? (
        <RestitutionModal
          projet={restitution}
          onClose={() => {
            setRestitution(null)
          }}
        />
      ) : null}
    </div>
  )
}

function BonModal({ id, onClose }: { id: string; onClose: () => void }) {
  const bon = useQuery({ queryKey: ['remises', 'bon', id], queryFn: () => remisesApi.lire(id) })
  return (
    <Modal open size="xl" title={bon.data ? `Bon de remise : ${bon.data.projet.titre}` : 'Bon de remise'} onClose={onClose}>
      {bon.data ? <BonRemiseDetail bon={bon.data} /> : <Spinner label="Chargement…" />}
    </Modal>
  )
}

function RestitutionModal({ projet, onClose }: { projet: ProjetATraiter; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const materiel = useQuery({ queryKey: ['materiel', projet.id], queryFn: () => materielApi.projet(projet.id) })
  const [saisies, setSaisies] = useState<Record<string, { etat: string; decision: string; commentaire: string }>>({})
  const [commentaire, setCommentaire] = useState('')
  const enCours = (materiel.data?.remis ?? []).filter((a) => a.en_cours)
  const valeur = (id: string, proprietaire: boolean) => saisies[id] ?? { etat: 'BON_ETAT', decision: proprietaire ? 'RENDU_PROPRIETAIRE' : 'REINTEGRE', commentaire: '' }
  const envoi = useMutation({
    mutationFn: () =>
      remisesApi.restituer(
        projet.id,
        enCours.map((a) => {
          const v = valeur(a.id, a.propriete === 'Étudiant')
          return { affectation_id: a.id, etat: v.etat, decision: v.decision, ...(v.commentaire ? { commentaire: v.commentaire } : {}) }
        }),
        commentaire.trim(),
      ),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['remises'] })
      void client.invalidateQueries({ queryKey: ['materiel'] })
      onClose()
    },
  })
  return (
    <Modal
      open
      size="xl"
      title={`Restitution : ${projet.titre}`}
      onClose={onClose}
      footer={
        <Button
          loading={envoi.isPending}
          icon={<RotateCcw aria-hidden className="size-4" />}
          onClick={() => {
            envoi.mutate()
          }}
        >
          Enregistrer la restitution
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <p className="text-sm text-fg-muted">
          Inspectez chaque composant : bon état → réintégré ; conservé dans le prototype ; endommagé, manquant ou consommé → au rebut ; achat personnel → rendu à son propriétaire.
        </p>
        {materiel.isPending ? (
          <ChargementPage label="Chargement…" />
        ) : materiel.isError ? (
          <ErreurRequete erreur={materiel.error} onRessayer={() => void materiel.refetch()} />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {enCours.map((a) => {
              const v = valeur(a.id, a.propriete === 'Étudiant')
              const maj = (champ: 'etat' | 'decision' | 'commentaire', x: string) => {
                setSaisies((s) => ({ ...s, [a.id]: { ...v, [champ]: x } }))
              }
              return (
                <li key={a.id} className="grid grid-cols-1 items-end gap-3 py-3 md:grid-cols-[1fr_12rem_12rem]">
                  <span className="text-sm">
                    <strong className="text-fg">{a.designation}</strong>
                    <span className="block text-xs text-fg-subtle">
                      {a.identifiant} · {a.propriete}
                    </span>
                  </span>
                  <Select
                    id={`etat-${a.id}`}
                    label="État"
                    options={ETATS_RESTITUTION}
                    value={v.etat}
                    onChange={(e) => {
                      maj('etat', e.target.value)
                    }}
                  />
                  <Select
                    id={`decision-${a.id}`}
                    label="Décision"
                    options={DECISIONS_RESTITUTION}
                    value={v.decision}
                    onChange={(e) => {
                      maj('decision', e.target.value)
                    }}
                  />
                </li>
              )
            })}
          </ul>
        )}
        <Textarea
          placeholder="ex. Matériel rendu propre et complet"
          id="restitution-commentaire"
          label="Commentaire général (facultatif)"
          value={commentaire}
          onChange={(e) => {
            setCommentaire(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}

export function MaterielEmpruntePage() {
  const materiel = useQuery({ queryKey: ['materiel', 'emprunte'], queryFn: () => materielApi.emprunte() })
  const colonnes: Colonne<MaterielEmprunte>[] = [
    {
      cle: 'composant',
      titre: 'Composant',
      rendu: (m) => (
        <span className="flex flex-col">
          <strong className="text-fg">{m.designation}</strong>
          <span className="text-xs text-fg-subtle">
            {m.identifiant} · {m.propriete}
          </span>
        </span>
      ),
    },
    {
      cle: 'projet',
      titre: 'Projet',
      rendu: (m) => (
        <Link className="hover:text-forest hover:underline" to={`/projets/${m.projet.id}?onglet=materiel`}>
          {m.projet.titre}
        </Link>
      ),
    },
    { cle: 'equipe', titre: 'Équipe', rendu: (m) => m.projet.equipe },
    { cle: 'date', titre: 'Remis le', rendu: (m) => formatDateHeure(m.remis_le) },
  ]
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace enseignant"
        title="Matériel emprunté"
        description="Le matériel du laboratoire actuellement entre les mains des équipes que vous encadrez."
        icon={<PackageOpen aria-hidden className="size-5" />}
      />
      <Card>
        <DataTable
          legende="Matériel emprunté"
          colonnes={colonnes}
          lignes={materiel.data}
          cleLigne={(m) => m.id}
          chargement={materiel.isPending}
          vide={{ titre: 'Aucun matériel emprunté', icone: <PackageOpen aria-hidden className="size-7" /> }}
        />
      </Card>
    </div>
  )
}
