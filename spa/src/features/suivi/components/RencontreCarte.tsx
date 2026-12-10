import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, CalendarX2, CheckCheck, ClipboardPen, FileSearch, MapPin, MonitorSmartphone, NotebookText, Undo2, UsersRound } from 'lucide-react'
import { Badge, Button, Modal, useToast } from '@/components/ui'
import { formatDateHeure } from '@/lib/format'
import { rencontresApi } from '../api'
import type { Rencontre } from '../types'
import { MotifModal } from './MotifModal'
import { CompteRenduModal, ExamenCompteRenduModal, ReporterRencontreModal, TerminerRencontreModal } from './RencontreModals'

const TON_RENCONTRE = {
  PLANIFIEE: 'info',
  REPORTEE: 'warning',
  TERMINEE: 'success',
  ANNULEE: 'neutral',
} as const
const TON_CR = {
  BROUILLON: 'neutral',
  SOUMIS: 'info',
  APPROUVE: 'success',
  MODIFICATION_DEMANDEE: 'warning',
} as const

type Action = 'reporter' | 'annuler' | 'terminer' | 'rediger' | 'examiner' | 'versions' | null

export function RencontreCarte({ rencontre, vueEnseignant }: { rencontre: Rencontre; vueEnseignant: boolean }) {
  const [action, setAction] = useState<Action>(null)
  const toast = useToast()
  const client = useQueryClient()
  const annulation = useMutation({
    mutationFn: (motif: string) => rencontresApi.annuler(rencontre.id, motif),
    onSuccess: () => {
      toast.show('Rencontre annulée : les participants sont prévenus.', 'success')
      void client.invalidateQueries({ queryKey: ['rencontres'] })
      void client.invalidateQueries({ queryKey: ['tableau-de-bord'] })
      setAction(null)
    },
  })
  const cr = rencontre.compte_rendu
  const p = rencontre.permissions
  const fermer = () => {
    setAction(null)
  }

  return (
    <article aria-label={`Rencontre ${rencontre.objet}`} className="apparition flex flex-col gap-3 rounded-xl border border-border bg-surface p-5 shadow-card">
      <div className="flex items-start gap-3">
        <span className="grid size-10 shrink-0 place-items-center rounded-[10px] bg-violet-soft text-violet">
          <CalendarClock aria-hidden className="size-5" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
          <h2 className="font-extrabold text-fg">{rencontre.objet}</h2>
          <p className="text-xs text-fg-subtle">
            {vueEnseignant ? `Équipe ${rencontre.projet.equipe} · ` : `Avec ${rencontre.enseignant.nom_complet} · `}
            {rencontre.projet.titre}
          </p>
        </div>
        <Badge tone={TON_RENCONTRE[rencontre.statut.code]}>{rencontre.statut.libelle}</Badge>
      </div>

      <div className="flex flex-wrap gap-x-5 gap-y-1 text-[0.86rem] text-fg-muted">
        <span className="flex items-center gap-1.5">
          <CalendarClock aria-hidden className="size-4" />
          {formatDateHeure(rencontre.date_effective ?? rencontre.date_prevue)}
        </span>
        <span className="flex items-center gap-1.5">
          {rencontre.forme.code === 'EN_LIGNE' ? <MonitorSmartphone aria-hidden className="size-4" /> : <MapPin aria-hidden className="size-4" />}
          {rencontre.forme.libelle}
          {rencontre.lieu ? ` · ${rencontre.lieu}` : ''}
        </span>
        <span className="flex items-center gap-1.5">
          <UsersRound aria-hidden className="size-4" />
          {rencontre.participants.map((x) => (x.present === false ? `${x.nom_complet} (absent)` : x.nom_complet)).join(', ')}
        </span>
      </div>
      {rencontre.motif_report && rencontre.statut.code === 'REPORTEE' ? (
        <p className="text-xs text-warning">
          Reportée (initialement le {formatDateHeure(rencontre.date_initiale)}) : {rencontre.motif_report}
        </p>
      ) : null}
      {rencontre.motif_annulation ? <p className="text-xs text-fg-subtle">Motif d'annulation : {rencontre.motif_annulation}</p> : null}

      {cr ? (
        <div className="flex flex-wrap items-center gap-2 rounded-lg bg-surface-muted px-3 py-2 text-[0.84rem]">
          <NotebookText aria-hidden className="size-4 text-fg-muted" />
          <span className="font-bold text-fg">Compte rendu</span>
          <Badge tone={TON_CR[cr.statut.code]}>{cr.statut.libelle}</Badge>
          {cr.versions.length ? (
            <button
              type="button"
              className="ml-auto text-xs font-bold text-forest hover:underline"
              onClick={() => {
                setAction('versions')
              }}
            >
              {cr.versions.length} version{cr.versions.length > 1 ? 's' : ''} soumise{cr.versions.length > 1 ? 's' : ''}
            </button>
          ) : null}
        </div>
      ) : rencontre.statut.code === 'TERMINEE' ? (
        <p className="text-xs text-fg-subtle">Compte rendu attendu de l'équipe.</p>
      ) : null}

      <div className="flex flex-wrap justify-end gap-2">
        {p.reporter ? (
          <Button
            size="sm"
            variant="secondary"
            icon={<Undo2 aria-hidden className="size-4" />}
            onClick={() => {
              setAction('reporter')
            }}
          >
            Reporter
          </Button>
        ) : null}
        {p.annuler ? (
          <Button
            size="sm"
            variant="ghost"
            icon={<CalendarX2 aria-hidden className="size-4" />}
            onClick={() => {
              setAction('annuler')
            }}
          >
            Annuler
          </Button>
        ) : null}
        {p.terminer ? (
          <Button
            size="sm"
            icon={<CheckCheck aria-hidden className="size-4" />}
            onClick={() => {
              setAction('terminer')
            }}
          >
            Terminer
          </Button>
        ) : null}
        {p.rediger ? (
          <Button
            size="sm"
            icon={<ClipboardPen aria-hidden className="size-4" />}
            onClick={() => {
              setAction('rediger')
            }}
          >
            {cr ? 'Reprendre le compte rendu' : 'Rédiger le compte rendu'}
          </Button>
        ) : null}
        {p.examiner ? (
          <Button
            size="sm"
            icon={<FileSearch aria-hidden className="size-4" />}
            onClick={() => {
              setAction('examiner')
            }}
          >
            Examiner le compte rendu
          </Button>
        ) : null}
      </div>

      {action === 'reporter' ? <ReporterRencontreModal rencontre={rencontre} onClose={fermer} /> : null}
      {action === 'terminer' ? <TerminerRencontreModal rencontre={rencontre} onClose={fermer} /> : null}
      {action === 'rediger' ? <CompteRenduModal rencontre={rencontre} onClose={fermer} /> : null}
      {action === 'examiner' ? <ExamenCompteRenduModal rencontre={rencontre} onClose={fermer} /> : null}
      {action === 'annuler' ? (
        <MotifModal
          title="Annuler la rencontre"
          label="Motif de l'annulation"
          confirmLabel="Annuler la rencontre"
          description={`« ${rencontre.objet} » du ${formatDateHeure(rencontre.date_prevue)}. Les participants seront prévenus.`}
          icon={<CalendarX2 aria-hidden className="size-4" />}
          loading={annulation.isPending}
          erreur={annulation.error}
          onConfirm={(motif) => {
            annulation.mutate(motif)
          }}
          onClose={fermer}
        />
      ) : null}
      {action === 'versions' && cr ? <VersionsModal rencontre={rencontre} onClose={fermer} /> : null}
    </article>
  )
}

function VersionsModal({ rencontre, onClose }: { rencontre: Rencontre; onClose: () => void }) {
  const versions = rencontre.compte_rendu?.versions ?? []
  return (
    <Modal open size="lg" title={`Versions du compte rendu : ${rencontre.objet}`} onClose={onClose}>
      <ol className="flex flex-col gap-3">
        {versions.map((v) => (
          <li key={v.version} className="flex flex-col gap-1 rounded-lg border border-border p-3 text-sm">
            <p className="flex flex-wrap items-center gap-2 text-xs text-fg-subtle">
              <strong className="text-fg">Version {v.version}</strong> soumise le {formatDateHeure(v.soumis_le)} par {v.redacteur ?? 'un auteur inconnu'}
              {v.decision ? <Badge tone={v.decision === 'Approuvé' ? 'success' : 'warning'}>{v.decision}</Badge> : <Badge tone="info">En attente d'examen</Badge>}
            </p>
            <p className="whitespace-pre-line text-fg">{v.grandes_lignes}</p>
            {v.commentaire_enseignant ? (
              <p className="text-xs text-fg-muted">
                <strong>{v.examinateur ?? 'Encadrant'} :</strong> {v.commentaire_enseignant}
              </p>
            ) : null}
          </li>
        ))}
      </ol>
    </Modal>
  )
}
