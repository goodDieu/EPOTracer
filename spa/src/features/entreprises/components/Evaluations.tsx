import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Award, Save, Send } from 'lucide-react'
import { Alert, Badge, Button, Card, CardBody, CardHeader, Input, Modal, Select, Textarea, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure, NON_RENSEIGNE } from '@/lib/format'
import { entreprisesApi } from '../api'

const note20 = (n: number | null) => (n === null ? NON_RENSEIGNE : `${String(n).replace('.', ',')} / 20`)

/** Évaluations publiées par l'entreprise marraine, visibles par l'équipe, l'encadrement et le département. */
export function EvaluationsProjet({ projetId }: { projetId: string }) {
  const evaluations = useQuery({ queryKey: ['evaluations', projetId], queryFn: () => entreprisesApi.evaluations(projetId) })
  if (evaluations.isPending || !evaluations.data?.length) return null
  return (
    <>
      {evaluations.data.map((e) => (
        <Card key={e.id}>
          <CardHeader
            title={`Évaluation de ${e.entreprise}`}
            description={`${e.grille.intitule}${e.publiee_le ? ` · publiée le ${formatDateHeure(e.publiee_le)}` : ''}`}
            icon={<Award aria-hidden className="size-4 text-forest" />}
          />
          <CardBody>
            <div className="mb-3 flex items-center gap-3">
              <Badge tone={e.statut.code === 'PUBLIEE' ? 'success' : 'neutral'}>{e.statut.libelle}</Badge>
              <span className="text-lg font-extrabold text-fg">{note20(e.note_globale)}</span>
            </div>
            <ul className="flex flex-col divide-y divide-border text-sm">
              {e.notes.map((n) => (
                <li key={n.critere_id} className="flex flex-wrap gap-3 py-2">
                  <span className="min-w-0 flex-1">
                    <strong className="text-fg">{n.critere}</strong> <span className="text-xs text-fg-subtle">(poids {n.poids} %)</span>
                    {n.commentaire ? <span className="block text-fg-muted">{n.commentaire}</span> : null}
                  </span>
                  <span className="font-bold">{n.note === null ? NON_RENSEIGNE : `${n.note} / ${n.bareme}`}</span>
                </li>
              ))}
            </ul>
            {e.commentaire ? <p className="mt-3 text-sm text-fg-muted">{e.commentaire}</p> : null}
          </CardBody>
        </Card>
      ))}
    </>
  )
}

/** Évaluation d'un projet parrainé par l'entreprise : grille, notes par critère, brouillon ou publication. */
export function EvaluationModal({ projet, onClose }: { projet: { id: string; titre: string }; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const grilles = useQuery({ queryKey: ['grilles'], queryFn: () => entreprisesApi.grilles() })
  const existante = useQuery({ queryKey: ['evaluations', projet.id], queryFn: () => entreprisesApi.evaluations(projet.id) })
  const brouillon = existante.data?.find((e) => e.statut.code === 'BROUILLON')
  const [grilleId, setGrilleId] = useState<string | null>(null)
  const [notes, setNotes] = useState<Record<string, { note: string; commentaire: string }>>({})
  const [commentaire, setCommentaire] = useState<string | null>(null)
  const grilleChoisie = grilleId ?? brouillon?.grille.id ?? grilles.data?.[0]?.id ?? ''
  const grille = grilles.data?.find((g) => g.id === grilleChoisie)
  const valeur = (id: string) =>
    notes[id] ?? { note: String(brouillon?.notes.find((n) => n.critere_id === id)?.note ?? ''), commentaire: brouillon?.notes.find((n) => n.critere_id === id)?.commentaire ?? '' }
  const envoi = useMutation({
    mutationFn: (publier: boolean) =>
      entreprisesApi.evaluer(projet.id, {
        grille_id: grilleChoisie,
        publier,
        commentaire: commentaire ?? brouillon?.commentaire ?? '',
        notes: (grille?.criteres ?? [])
          .filter((c) => valeur(c.id).note !== '')
          .map((c) => ({ critere_id: c.id, note: Number(valeur(c.id).note), ...(valeur(c.id).commentaire ? { commentaire: valeur(c.id).commentaire } : {}) })),
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['evaluations'] })
      void client.invalidateQueries({ queryKey: ['entreprise'] })
      onClose()
    },
  })
  const estimation = grille?.criteres.every((c) => valeur(c.id).note !== '') ? grille.criteres.reduce((s, c) => s + (Number(valeur(c.id).note) / c.bareme) * c.poids, 0) / 5 : null
  return (
    <Modal
      open
      size="lg"
      title={`Évaluer « ${projet.titre} »`}
      onClose={onClose}
      footer={
        <>
          <Button
            variant="secondary"
            loading={envoi.isPending && !envoi.variables}
            icon={<Save aria-hidden className="size-4" />}
            onClick={() => {
              envoi.mutate(false)
            }}
          >
            Enregistrer le brouillon
          </Button>
          <Button
            loading={envoi.isPending && envoi.variables}
            icon={<Send aria-hidden className="size-4" />}
            onClick={() => {
              envoi.mutate(true)
            }}
          >
            Publier l'évaluation
          </Button>
        </>
      }
    >
      {grilles.isPending || existante.isPending ? (
        <ChargementPage compact label="Chargement…" />
      ) : existante.isError ? (
        <ErreurRequete compact erreur={existante.error} onRessayer={() => void existante.refetch()} />
      ) : !grilles.data?.length ? (
        <Alert tone="info">Aucune grille d'évaluation n'est encore publiée par l'administration.</Alert>
      ) : (
        <div className="flex flex-col gap-4">
          {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
          <Select
            id="evaluation-grille"
            label="Grille"
            options={grilles.data.map((g) => ({ value: g.id, label: `${g.intitule} (v${g.version})` }))}
            value={grilleChoisie}
            onChange={(e) => {
              setGrilleId(e.target.value)
            }}
          />
          {grille?.criteres.map((c) => (
            <div key={c.id} className="grid grid-cols-1 gap-3 rounded-xl border border-border p-3 sm:grid-cols-[1fr_8rem]">
              <div>
                <p className="font-bold text-fg">
                  {c.intitule} <span className="text-xs font-normal text-fg-subtle">· poids {c.poids} %</span>
                </p>
                {c.description ? <p className="text-xs text-fg-muted">{c.description}</p> : null}
                <Input
                  placeholder="ex. Prototype robuste, bien documenté"
                  id={`commentaire-${c.id}`}
                  label="Commentaire"
                  value={valeur(c.id).commentaire}
                  onChange={(e) => {
                    setNotes((n) => ({ ...n, [c.id]: { ...valeur(c.id), commentaire: e.target.value } }))
                  }}
                />
              </div>
              <Input
                placeholder="ex. 15"
                id={`note-${c.id}`}
                type="number"
                min={0}
                max={c.bareme}
                step="0.5"
                label={`Note / ${c.bareme}`}
                value={valeur(c.id).note}
                onChange={(e) => {
                  setNotes((n) => ({ ...n, [c.id]: { ...valeur(c.id), note: e.target.value } }))
                }}
              />
            </div>
          ))}
          <p className="text-right text-sm text-fg-muted">
            Note globale estimée : <strong className="text-fg">{estimation === null ? 'non calculée' : `${estimation.toFixed(2).replace('.', ',')} / 20`}</strong>
          </p>
          <Textarea
            placeholder="ex. Équipe sérieuse, résultat réutilisable"
            id="evaluation-commentaire"
            label="Appréciation générale"
            value={commentaire ?? brouillon?.commentaire ?? ''}
            onChange={(e) => {
              setCommentaire(e.target.value)
            }}
          />
        </div>
      )}
    </Modal>
  )
}
