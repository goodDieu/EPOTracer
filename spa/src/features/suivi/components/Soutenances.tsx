import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Award, CalendarX2, MapPin, Plus, Presentation, Trash2, UsersRound } from 'lucide-react'
import { Alert, Badge, Button, IconButton, Input, Modal, Select, Textarea, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { enseignantsApi, soutenancesApi } from '../api'
import { dansLeFutur, depuisChampDateHeure, ROLES_JURY } from '../libelles'
import type { Soutenance } from '../types'
import { MotifModal } from './MotifModal'

const TON = {
  PLANIFIEE: 'info',
  TENUE: 'success',
  ANNULEE: 'neutral',
} as const

function useRafraichir() {
  const client = useQueryClient()
  return () => {
    void client.invalidateQueries({ queryKey: ['soutenances'] })
    void client.invalidateQueries({ queryKey: ['projet'] })
    void client.invalidateQueries({ queryKey: ['tableau-de-bord'] })
  }
}

export function SoutenanceCarte({ soutenance, gerer }: { soutenance: Soutenance; gerer: boolean }) {
  const [action, setAction] = useState<'annuler' | 'resultat' | null>(null)
  const toast = useToast()
  const rafraichir = useRafraichir()
  const annulation = useMutation({
    mutationFn: (motif: string) => soutenancesApi.annuler(soutenance.id, motif),
    onSuccess: () => {
      toast.show("Soutenance annulée : l'équipe et le jury sont prévenus.", 'success')
      rafraichir()
      setAction(null)
    },
  })
  const planifiee = soutenance.statut.code === 'PLANIFIEE'

  return (
    <article aria-label={`Soutenance ${soutenance.projet.titre}`} className="apparition flex flex-col gap-3 rounded-xl border border-border bg-surface p-5 shadow-card">
      <div className="flex items-start gap-3">
        <span className="grid size-10 shrink-0 place-items-center rounded-[10px] bg-blue-soft text-info">
          <Presentation aria-hidden className="size-5" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
          <h2 className="font-extrabold text-fg">{soutenance.projet.titre}</h2>
          <p className="text-xs text-fg-subtle">
            Équipe {soutenance.projet.equipe} · {soutenance.projet.type_projet}
          </p>
        </div>
        <Badge tone={TON[soutenance.statut.code]}>{soutenance.statut.libelle}</Badge>
      </div>
      <p className="flex flex-wrap gap-x-5 gap-y-1 text-[0.86rem] text-fg-muted">
        <span className="flex items-center gap-1.5">
          <Presentation aria-hidden className="size-4" />
          {formatDateHeure(soutenance.date)}
        </span>
        <span className="flex items-center gap-1.5">
          <MapPin aria-hidden className="size-4" />
          {soutenance.lieu}
        </span>
      </p>
      <p className="flex items-start gap-1.5 text-[0.86rem] text-fg-muted">
        <UsersRound aria-hidden className="mt-0.5 size-4 shrink-0" />
        <span>Jury : {soutenance.jury.map((m) => `${m.nom_complet} (${m.role.libelle})`).join(', ')}</span>
      </p>
      {soutenance.resultat ? (
        <p className="rounded-lg bg-success-soft px-3 py-2 text-[0.86rem] text-fg">
          <strong>Résultat :</strong> {soutenance.resultat}
          {soutenance.note !== null ? `, note : ${String(soutenance.note).replace('.', ',')} / 20` : ''}
        </p>
      ) : null}
      {gerer && planifiee ? (
        <div className="flex flex-wrap justify-end gap-2">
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
          <Button
            size="sm"
            icon={<Award aria-hidden className="size-4" />}
            onClick={() => {
              setAction('resultat')
            }}
          >
            Saisir le résultat
          </Button>
        </div>
      ) : null}
      {action === 'annuler' ? (
        <MotifModal
          title="Annuler la soutenance"
          label="Motif de l'annulation"
          confirmLabel="Annuler la soutenance"
          description={`Soutenance de « ${soutenance.projet.titre} » du ${formatDateHeure(soutenance.date)}.`}
          icon={<CalendarX2 aria-hidden className="size-4" />}
          loading={annulation.isPending}
          erreur={annulation.error}
          onConfirm={(motif) => {
            annulation.mutate(motif)
          }}
          onClose={() => {
            setAction(null)
          }}
        />
      ) : null}
      {action === 'resultat' ? (
        <ResultatModal
          soutenance={soutenance}
          onClose={() => {
            setAction(null)
          }}
        />
      ) : null}
    </article>
  )
}

function ResultatModal({ soutenance, onClose }: { soutenance: Soutenance; onClose: () => void }) {
  const [resultat, setResultat] = useState('')
  const [note, setNote] = useState('')
  const [tente, setTente] = useState(false)
  const toast = useToast()
  const rafraichir = useRafraichir()
  const valeurNote = note === '' ? null : Number(note.replace(',', '.'))
  const noteInvalide = valeurNote !== null && (Number.isNaN(valeurNote) || valeurNote < 0 || valeurNote > 20)
  const envoi = useMutation({
    mutationFn: () => soutenancesApi.resultat(soutenance.id, resultat.trim(), valeurNote),
    onSuccess: () => {
      toast.show('Résultat enregistré : le projet est soutenu.', 'success')
      rafraichir()
      onClose()
    },
  })
  return (
    <Modal
      open
      title={`Résultat : ${soutenance.projet.titre}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={envoi.isPending}
            icon={<Award aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (resultat.trim().length >= 2 && !noteInvalide) envoi.mutate()
            }}
          >
            Enregistrer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <Textarea
          placeholder="ex. Admis, mention bien"
          id="resultat"
          label="Résultat et appréciation du jury"
          value={resultat}
          onChange={(e) => {
            setResultat(e.target.value)
          }}
          error={tente && resultat.trim().length < 2 ? 'Indiquez le résultat.' : undefined}
        />
        <Input
          placeholder="ex. 15,5"
          id="note"
          label="Note sur 20 (facultative)"
          inputMode="decimal"
          value={note}
          onChange={(e) => {
            setNote(e.target.value)
          }}
          error={tente && noteInvalide ? 'Note entre 0 et 20.' : undefined}
        />
      </div>
    </Modal>
  )
}

interface MembreSaisi {
  enseignant_id: string
  role: string
}

/** Planification d'une soutenance par le chef de département : date, lieu et jury (un seul président). */
export function PlanifierSoutenanceModal({ projets, onClose }: { projets: { id: string; libelle: string }[]; onClose: () => void }) {
  const enseignants = useQuery({
    queryKey: ['references', 'enseignants'],
    queryFn: () => enseignantsApi.lister(),
  })
  const [projetId, setProjetId] = useState(projets.length === 1 ? (projets[0]?.id ?? '') : '')
  const [date, setDate] = useState('')
  const [lieu, setLieu] = useState('')
  const [jury, setJury] = useState<MembreSaisi[]>([
    { enseignant_id: '', role: 'PRESIDENT' },
    { enseignant_id: '', role: 'EXAMINATEUR' },
  ])
  const [tente, setTente] = useState(false)
  const toast = useToast()
  const rafraichir = useRafraichir()
  const presidents = jury.filter((m) => m.role === 'PRESIDENT').length
  const choisis = jury.map((m) => m.enseignant_id).filter(Boolean)
  const erreurs = {
    projet: projetId ? undefined : 'Choisissez le projet.',
    date: dansLeFutur(date) ? undefined : 'Choisissez une date à venir.',
    lieu: lieu.trim().length >= 2 ? undefined : 'Indiquez le lieu.',
    jury:
      choisis.length < jury.length
        ? 'Choisissez chaque membre du jury.'
        : new Set(choisis).size !== choisis.length
          ? 'Un enseignant ne peut siéger qu’une fois.'
          : presidents !== 1
            ? 'Le jury compte exactement un président.'
            : undefined,
  }
  const valide = Object.values(erreurs).every((e) => e === undefined)
  const planification = useMutation({
    mutationFn: () =>
      soutenancesApi.planifier(projetId, {
        date: depuisChampDateHeure(date),
        lieu: lieu.trim(),
        jury,
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      rafraichir()
      onClose()
    },
  })
  const options = (enseignants.data ?? []).map((e) => ({
    value: e.id,
    label: e.libelle,
  }))

  return (
    <Modal
      open
      size="lg"
      title="Planifier une soutenance"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={planification.isPending}
            icon={<Presentation aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (valide) planification.mutate()
            }}
          >
            Planifier
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {planification.isError ? <Alert tone="danger">{messageErreur(planification.error)}</Alert> : null}
        {projets.length > 1 ? (
          <Select
            id="soutenance-projet"
            label="Projet"
            placeholder="Choisir le projet"
            options={projets.map((p) => ({ value: p.id, label: p.libelle }))}
            value={projetId}
            onChange={(e) => {
              setProjetId(e.target.value)
            }}
            error={tente ? erreurs.projet : undefined}
          />
        ) : null}
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input
            id="soutenance-date"
            type="datetime-local"
            label="Date et heure"
            value={date}
            onChange={(e) => {
              setDate(e.target.value)
            }}
            error={tente ? erreurs.date : undefined}
          />
          <Input
            id="soutenance-lieu"
            label="Lieu"
            placeholder="Amphithéâtre A"
            value={lieu}
            onChange={(e) => {
              setLieu(e.target.value)
            }}
            error={tente ? erreurs.lieu : undefined}
          />
        </div>
        <fieldset className="flex flex-col gap-3">
          <legend className="mb-1 text-[0.86rem] font-bold text-info">Jury</legend>
          {jury.map((m, i) => (
            <div key={i} className="grid grid-cols-[1fr_11rem_auto] items-end gap-2">
              <Select
                id={`jury-${i}`}
                label={`Membre ${i + 1}`}
                placeholder="Choisir un enseignant"
                options={options}
                value={m.enseignant_id}
                onChange={(e) => {
                  setJury((j) => j.map((x, k) => (k === i ? { ...x, enseignant_id: e.target.value } : x)))
                }}
              />
              <Select
                id={`jury-role-${i}`}
                label="Rôle"
                options={ROLES_JURY}
                value={m.role}
                onChange={(e) => {
                  setJury((j) => j.map((x, k) => (k === i ? { ...x, role: e.target.value } : x)))
                }}
              />
              <IconButton
                label={`Retirer le membre ${i + 1}`}
                disabled={jury.length <= 2}
                onClick={() => {
                  setJury((j) => j.filter((_, k) => k !== i))
                }}
              >
                <Trash2 aria-hidden className="size-4" />
              </IconButton>
            </div>
          ))}
          {tente && erreurs.jury ? (
            <p role="alert" className="text-xs font-semibold text-danger">
              {erreurs.jury}
            </p>
          ) : null}
          <Button
            variant="secondary"
            size="sm"
            className="w-fit"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setJury((j) => [...j, { enseignant_id: '', role: 'EXAMINATEUR' }])
            }}
          >
            Ajouter un membre
          </Button>
        </fieldset>
      </div>
    </Modal>
  )
}
