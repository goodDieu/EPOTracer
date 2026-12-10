import { useState } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CalendarPlus, Trash2, CheckCheck, FileCheck2, Save, Send, Undo2 } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { Alert, Button, Input, Modal, Select, Textarea, useToast } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { rencontresApi, type ValeursCompteRendu } from '../api'
import { dansLeFutur, depuisChampDateHeure, FORMES_RENCONTRE, SATISFACTIONS, versChampDateHeure } from '../libelles'
import type { Rencontre } from '../types'

function useRafraichir() {
  const client = useQueryClient()
  return () => {
    void client.invalidateQueries({ queryKey: ['rencontres'] })
    void client.invalidateQueries({ queryKey: ['tableau-de-bord'] })
  }
}

const schemaPlanification = z.object({
  projet_id: z.string().min(1, 'Choisissez le projet.'),
  objet: z.string().trim().min(3, "Précisez l'objet de la rencontre.").max(255),
  forme: z.enum(['PRESENTIEL', 'EN_LIGNE']),
  lieu: z.string().trim().max(255),
  date_prevue: z.string().refine(dansLeFutur, 'Choisissez une date à venir.'),
})
type ValeursPlanification = z.infer<typeof schemaPlanification>

/** Planification d'une rencontre (étudiant avec son encadrant, ou enseignant avec une équipe encadrée). */
export function PlanifierRencontreModal({ projets, onClose }: { projets: { id: string; libelle: string }[]; onClose: () => void }) {
  const toast = useToast()
  const rafraichir = useRafraichir()
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<ValeursPlanification>({
    resolver: zodResolver(schemaPlanification),
    defaultValues: {
      projet_id: projets.length === 1 ? (projets[0]?.id ?? '') : '',
      objet: '',
      forme: 'PRESENTIEL',
      lieu: '',
      date_prevue: '',
    },
  })
  const planification = useMutation({
    mutationFn: (v: ValeursPlanification) =>
      rencontresApi.planifier({
        ...v,
        date_prevue: depuisChampDateHeure(v.date_prevue),
        ...(v.lieu ? { lieu: v.lieu } : {}),
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      rafraichir()
      onClose()
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['projet_id', 'objet', 'forme', 'lieu', 'date_prevue'])
    },
  })

  return (
    <Modal
      open
      title="Planifier une rencontre"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" form="formulaire-rencontre" loading={planification.isPending} icon={<CalendarPlus aria-hidden className="size-4" />}>
            Planifier
          </Button>
        </>
      }
    >
      <form
        id="formulaire-rencontre"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          planification.mutate(v)
        })}
      >
        {planification.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(planification.error)}</Alert> : null}
        <Select
          id="rencontre-projet"
          label="Projet"
          placeholder="Choisir le projet"
          options={projets.map((p) => ({ value: p.id, label: p.libelle }))}
          error={errors.projet_id?.message}
          {...register('projet_id')}
        />
        <Input id="rencontre-objet" label="Objet" placeholder="Point d'avancement, revue du prototype…" error={errors.objet?.message} {...register('objet')} />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Select id="rencontre-forme" label="Forme" options={FORMES_RENCONTRE} error={errors.forme?.message} {...register('forme')} />
          <Input id="rencontre-date" type="datetime-local" label="Date et heure" error={errors.date_prevue?.message} {...register('date_prevue')} />
        </div>
        <Input id="rencontre-lieu" label="Lieu ou lien de visioconférence" placeholder="Salle B12" error={errors.lieu?.message} {...register('lieu')} />
      </form>
    </Modal>
  )
}

/** Report d'une rencontre à une nouvelle date, avec motif. */
export function ReporterRencontreModal({ rencontre, onClose }: { rencontre: Rencontre; onClose: () => void }) {
  const toast = useToast()
  const rafraichir = useRafraichir()
  const [date, setDate] = useState(versChampDateHeure(rencontre.date_prevue))
  const [motif, setMotif] = useState('')
  const [tente, setTente] = useState(false)
  const report = useMutation({
    mutationFn: () => rencontresApi.reporter(rencontre.id, depuisChampDateHeure(date), motif.trim()),
    onSuccess: () => {
      toast.show('Rencontre reportée : les participants sont prévenus.', 'success')
      rafraichir()
      onClose()
    },
  })
  const erreurDate = tente && !dansLeFutur(date) ? 'Choisissez une date à venir.' : undefined
  const erreurMotif = tente && motif.trim().length < 3 ? 'Indiquez le motif du report.' : undefined

  return (
    <Modal
      open
      title="Reporter la rencontre"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={report.isPending}
            icon={<Undo2 aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (dansLeFutur(date) && motif.trim().length >= 3) report.mutate()
            }}
          >
            Reporter
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <p className="text-sm text-fg-muted">
          « {rencontre.objet} », prévue le {formatDateHeure(rencontre.date_prevue)}.
        </p>
        {report.isError ? <Alert tone="danger">{messageErreur(report.error)}</Alert> : null}
        <Input
          id="report-date"
          type="datetime-local"
          label="Nouvelle date"
          value={date}
          onChange={(e) => {
            setDate(e.target.value)
          }}
          error={erreurDate}
        />
        <Textarea
          placeholder="ex. Conseil de département"
          id="report-motif"
          label="Motif du report"
          value={motif}
          onChange={(e) => {
            setMotif(e.target.value)
          }}
          error={erreurMotif}
        />
      </div>
    </Modal>
  )
}

/** Clôture d'une rencontre par l'enseignant, avec les présences. */
export function TerminerRencontreModal({ rencontre, onClose }: { rencontre: Rencontre; onClose: () => void }) {
  const toast = useToast()
  const rafraichir = useRafraichir()
  const [presences, setPresences] = useState<Record<string, boolean>>(Object.fromEntries(rencontre.participants.map((p) => [p.id, true])))
  const cloture = useMutation({
    mutationFn: () => rencontresApi.terminer(rencontre.id, presences),
    onSuccess: () => {
      toast.show("Rencontre terminée : l'équipe peut rédiger le compte rendu.", 'success')
      rafraichir()
      onClose()
    },
  })

  return (
    <Modal
      open
      title="Terminer la rencontre"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={cloture.isPending}
            icon={<CheckCheck aria-hidden className="size-4" />}
            onClick={() => {
              cloture.mutate()
            }}
          >
            Enregistrer les présences
          </Button>
        </>
      }
    >
      <fieldset className="flex flex-col gap-2">
        <legend className="mb-2 text-[0.86rem] font-bold text-info">Étudiants présents</legend>
        {cloture.isError ? <Alert tone="danger">{messageErreur(cloture.error)}</Alert> : null}
        {rencontre.participants.map((p) => (
          <label key={p.id} className="flex items-center gap-3 rounded-lg border border-border px-3 py-2 text-sm text-fg">
            <input
              type="checkbox"
              className="size-4 accent-[var(--color-forest)]"
              checked={presences[p.id] ?? false}
              onChange={(e) => {
                setPresences((actuelles) => ({
                  ...actuelles,
                  [p.id]: e.target.checked,
                }))
              }}
            />
            {p.nom_complet}
          </label>
        ))}
      </fieldset>
    </Modal>
  )
}

const schemaCompteRendu = z.object({
  grandes_lignes: z.string().trim().min(10, 'Résumez les grandes lignes (10 caractères au moins).').max(10000),
  recommandations: z.string().max(10000),
  suggestions: z.string().max(10000),
  remarques: z.string().max(10000),
  constat: z.string().max(10000),
  etat_satisfaction: z.string(),
})

/** Rédaction du compte rendu (brouillon puis soumission à l'encadrant). */
export function CompteRenduModal({ rencontre, onClose }: { rencontre: Rencontre; onClose: () => void }) {
  const toast = useToast()
  const rafraichir = useRafraichir()
  const cr = rencontre.compte_rendu
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<z.infer<typeof schemaCompteRendu>>({
    resolver: zodResolver(schemaCompteRendu),
    defaultValues: {
      grandes_lignes: cr?.grandes_lignes ?? '',
      recommandations: cr?.recommandations ?? '',
      suggestions: cr?.suggestions ?? '',
      remarques: cr?.remarques ?? '',
      constat: cr?.constat ?? '',
      etat_satisfaction: cr?.etat_satisfaction?.code ?? '',
    },
  })
  const enregistrement = useMutation({
    mutationFn: async ({ valeurs, soumettre }: { valeurs: ValeursCompteRendu; soumettre: boolean }) => {
      await rencontresApi.enregistrerCompteRendu(rencontre.id, valeurs)
      if (soumettre) await rencontresApi.soumettreCompteRendu(rencontre.id)
      return soumettre
    },
    onSuccess: (soumis) => {
      toast.show(soumis ? "Compte rendu soumis à l'encadrant." : 'Brouillon enregistré.', 'success')
      rafraichir()
      onClose()
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['grandes_lignes', 'recommandations', 'suggestions', 'remarques', 'constat', 'etat_satisfaction'])
    },
  })
  const envoyer = (soumettre: boolean) =>
    handleSubmit((v) => {
      const valeurs: ValeursCompteRendu = {
        grandes_lignes: v.grandes_lignes,
        recommandations: v.recommandations,
        suggestions: v.suggestions,
        remarques: v.remarques,
        constat: v.constat,
      }
      if (v.etat_satisfaction) valeurs.etat_satisfaction = v.etat_satisfaction
      enregistrement.mutate({ valeurs, soumettre })
    })

  const abandon = useMutation({
    mutationFn: () => rencontresApi.supprimerCompteRendu(rencontre.id),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      rafraichir()
      onClose()
    },
  })
  const brouillonSupprimable = cr?.statut.code === 'BROUILLON' && cr.versions.length === 0

  return (
    <Modal
      open
      size="lg"
      title={`Compte rendu : ${rencontre.objet}`}
      onClose={onClose}
      footer={
        <>
          {brouillonSupprimable ? (
            <Button
              variant="ghost"
              className="mr-auto"
              loading={abandon.isPending}
              icon={<Trash2 aria-hidden className="size-4" />}
              onClick={() => {
                abandon.mutate()
              }}
            >
              Supprimer le brouillon
            </Button>
          ) : null}
          <Button variant="secondary" onClick={() => void envoyer(false)()} loading={enregistrement.isPending && !enregistrement.variables.soumettre} icon={<Save aria-hidden className="size-4" />}>
            Enregistrer le brouillon
          </Button>
          <Button onClick={() => void envoyer(true)()} loading={enregistrement.isPending && enregistrement.variables.soumettre} icon={<Send aria-hidden className="size-4" />}>
            Soumettre à l'encadrant
          </Button>
        </>
      }
    >
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(e) => {
          e.preventDefault()
        }}
      >
        {cr?.statut.code === 'MODIFICATION_DEMANDEE' && cr.commentaire_enseignant ? (
          <Alert tone="warning" title="Modification demandée par l'encadrant">
            {cr.commentaire_enseignant}
          </Alert>
        ) : null}
        {enregistrement.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
        <Textarea
          placeholder="ex. Revue du prototype et choix des capteurs"
          id="cr-grandes-lignes"
          label="Grandes lignes"
          rows={5}
          error={errors.grandes_lignes?.message}
          {...register('grandes_lignes')}
        />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Textarea placeholder="ex. Comparer deux microcontrôleurs" id="cr-recommandations" label="Recommandations" {...register('recommandations')} />
          <Textarea placeholder="ex. Tester sur batterie" id="cr-suggestions" label="Suggestions" {...register('suggestions')} />
          <Textarea placeholder="ex. Absence excusée de Fatimata" id="cr-remarques" label="Remarques" {...register('remarques')} />
          <Textarea placeholder="ex. Avancement conforme au planning" id="cr-constat" label="Constat" {...register('constat')} />
        </div>
        <Select id="cr-satisfaction" label="État de satisfaction" placeholder="Non renseigné" options={SATISFACTIONS} {...register('etat_satisfaction')} />
      </form>
    </Modal>
  )
}

/** Examen d'un compte rendu soumis : approbation ou demande de modification motivée. */
export function ExamenCompteRenduModal({ rencontre, onClose }: { rencontre: Rencontre; onClose: () => void }) {
  const toast = useToast()
  const rafraichir = useRafraichir()
  const cr = rencontre.compte_rendu
  const [commentaire, setCommentaire] = useState('')
  const [tente, setTente] = useState(false)
  const examen = useMutation({
    mutationFn: (decision: 'APPROUVE' | 'MODIFICATION_DEMANDEE') => rencontresApi.examinerCompteRendu(rencontre.id, decision, commentaire.trim()),
    onSuccess: (_, decision) => {
      toast.show(decision === 'APPROUVE' ? 'Compte rendu approuvé.' : "Modification demandée à l'équipe.", 'success')
      rafraichir()
      onClose()
    },
  })
  if (!cr) return null
  const sections: [string, string | null][] = [
    ['Grandes lignes', cr.grandes_lignes],
    ['Recommandations', cr.recommandations],
    ['Suggestions', cr.suggestions],
    ['Remarques', cr.remarques],
    ['Constat', cr.constat],
  ]

  return (
    <Modal
      open
      size="lg"
      title={`Examiner le compte rendu : ${rencontre.objet}`}
      onClose={onClose}
      footer={
        <>
          <Button
            variant="secondary"
            loading={examen.isPending && examen.variables === 'MODIFICATION_DEMANDEE'}
            icon={<Undo2 aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (commentaire.trim().length >= 3) examen.mutate('MODIFICATION_DEMANDEE')
            }}
          >
            Demander une modification
          </Button>
          <Button
            loading={examen.isPending && examen.variables === 'APPROUVE'}
            icon={<FileCheck2 aria-hidden className="size-4" />}
            onClick={() => {
              examen.mutate('APPROUVE')
            }}
          >
            Approuver
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <p className="text-xs text-fg-subtle">
          Version {cr.revision} rédigée par {cr.redacteur ?? 'un auteur inconnu'} · {formatDateHeure(cr.modifie_le)}
          {cr.etat_satisfaction ? ` · ${cr.etat_satisfaction.libelle}` : ''}
        </p>
        <dl className="flex flex-col gap-3">
          {sections
            .filter(([, v]) => v)
            .map(([titre, valeur]) => (
              <div key={titre}>
                <dt className="text-[0.8rem] font-bold text-info">{titre}</dt>
                <dd className="text-sm whitespace-pre-line text-fg">{valeur}</dd>
              </div>
            ))}
        </dl>
        {examen.isError ? <Alert tone="danger">{messageErreur(examen.error)}</Alert> : null}
        <Textarea
          placeholder="ex. Ajoutez les décisions prises"
          id="examen-commentaire"
          label="Commentaire (obligatoire pour une demande de modification)"
          value={commentaire}
          onChange={(e) => {
            setCommentaire(e.target.value)
          }}
          error={tente && commentaire.trim().length < 3 ? 'Expliquez ce qui doit être modifié.' : undefined}
        />
      </div>
    </Modal>
  )
}
