import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, Pencil, Send, Undo2, XCircle } from 'lucide-react'
import { Alert, Button, Input, Modal, Tabs, Textarea, useToast, DefilementHorizontal } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatFcfa } from '@/lib/format'
import { achatsApi } from '../api'
import type { ListeAchat } from '../types'
import { BudgetCarte } from './BudgetCarte'
import { ListeAchatEditeur } from './ListeAchatEditeur'

type Mode = 'decision' | 'amendement' | 'rejet'

/** Traitement d'une liste par le CSAF : quantités accordées ligne par ligne, amendement motivé, rejet, transmission. */
export function DecisionCsafModal({ liste, onClose }: { liste: ListeAchat; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [mode, setMode] = useState<Mode>('decision')
  const [accordees, setAccordees] = useState<Record<string, string>>(Object.fromEntries(liste.lignes.map((l) => [l.id, String(l.quantite_demandee)])))
  const [motifsRefus, setMotifsRefus] = useState<Record<string, string>>({})
  const [amendes, setAmendes] = useState<Record<string, { quantite_demandee: string; prix_unitaire: string }>>(
    Object.fromEntries(liste.lignes.map((l) => [l.id, { quantite_demandee: String(l.quantite_demandee), prix_unitaire: String(l.prix_unitaire) }])),
  )
  const [texte, setTexte] = useState('')
  const [tente, setTente] = useState(false)
  const fini = (message: string) => {
    toast.show(message, 'success')
    void client.invalidateQueries({ queryKey: ['listes-achat'] })
    void client.invalidateQueries({ queryKey: ['budgets'] })
    onClose()
  }
  const envoi = useMutation({
    mutationFn: async (): Promise<string> => {
      if (mode === 'rejet') return (await achatsApi.rejeter(liste.id, texte.trim())).message
      if (mode === 'amendement') {
        const lignes = liste.lignes
          .filter((l) => Number(amendes[l.id]?.quantite_demandee) !== l.quantite_demandee || Number(amendes[l.id]?.prix_unitaire) !== l.prix_unitaire)
          .map((l) => ({ id: l.id, quantite_demandee: Number(amendes[l.id]?.quantite_demandee), prix_unitaire: Number(amendes[l.id]?.prix_unitaire) }))
        return (await achatsApi.amender(liste.id, texte.trim(), lignes)).message
      }
      const lignes = liste.lignes.map((l) => ({ id: l.id, quantite_accordee: Number(accordees[l.id] ?? 0), ...(motifsRefus[l.id] ? { motif_refus: motifsRefus[l.id] } : {}) }))
      return (await achatsApi.valider(liste.id, lignes, texte.trim())).message
    },
    onSuccess: fini,
  })
  const transmission = useMutation({ mutationFn: async () => (await achatsApi.transmettre(liste.id, texte.trim())).message, onSuccess: fini })
  const totalAccorde = liste.lignes.reduce((t, l) => t + Number(accordees[l.id] ?? 0) * l.prix_unitaire, 0)
  const refusSansMotif = liste.lignes.some((l) => Number(accordees[l.id] ?? 0) === 0 && !(motifsRefus[l.id] ?? '').trim())
  const valider = () => {
    setTente(true)
    if (mode === 'decision' && refusSansMotif) return
    if (mode !== 'decision' && texte.trim().length < 5) return
    envoi.mutate()
  }

  if (!liste.permissions.decider) {
    return (
      <Modal
        open
        size="xl"
        title={`Liste de ${liste.projet.equipe} : ${liste.projet.titre}`}
        onClose={onClose}
        footer={
          liste.permissions.transmettre ? (
            <Button
              loading={transmission.isPending}
              icon={<Send aria-hidden className="size-4" />}
              onClick={() => {
                transmission.mutate()
              }}
            >
              Transmettre au laboratoire
            </Button>
          ) : undefined
        }
      >
        <div className="flex flex-col gap-4">
          {transmission.isError ? <Alert tone="danger">{messageErreur(transmission.error)}</Alert> : null}
          {liste.permissions.transmettre ? (
            <>
              <p className="text-sm text-fg-muted">Laboratoire du projet : {liste.projet.laboratoire ?? 'non rattaché (le chef de département doit le choisir)'}</p>
              <Textarea
                placeholder="ex. Commande groupée possible avec la liste de Vision IA"
                id="transmission-commentaire"
                label="Commentaire pour le laboratoire (facultatif)"
                value={texte}
                onChange={(e) => {
                  setTexte(e.target.value)
                }}
              />
            </>
          ) : null}
          <ListeAchatEditeur liste={liste} />
        </div>
      </Modal>
    )
  }

  return (
    <Modal
      open
      size="xl"
      title={`Traiter la liste de ${liste.projet.equipe} : ${liste.projet.titre}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Fermer
          </Button>
          <Button
            variant={mode === 'rejet' ? 'danger' : 'primary'}
            loading={envoi.isPending}
            icon={mode === 'rejet' ? <XCircle aria-hidden className="size-4" /> : mode === 'amendement' ? <Pencil aria-hidden className="size-4" /> : <CheckCheck aria-hidden className="size-4" />}
            onClick={valider}
          >
            {mode === 'rejet' ? 'Rejeter la liste' : mode === 'amendement' ? 'Enregistrer l’amendement' : `Valider (${formatFcfa(totalAccorde)})`}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <BudgetCarte projetId={liste.projet.id} />
        <Tabs<Mode>
          label="Action"
          actif={mode}
          onChange={(m) => {
            setMode(m)
            setTente(false)
            setTexte('')
          }}
          onglets={[
            { cle: 'decision', libelle: 'Décision ligne par ligne', icone: <CheckCheck aria-hidden className="size-4" /> },
            { cle: 'amendement', libelle: 'Amender', icone: <Pencil aria-hidden className="size-4" /> },
            { cle: 'rejet', libelle: 'Rejeter', icone: <Undo2 aria-hidden className="size-4" /> },
          ]}
        />
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <DefilementHorizontal etiquette="Lignes de la liste d’achat">
          <table className="w-full min-w-[640px] text-left text-sm">
            <caption className="sr-only">Articles demandés</caption>
            <thead className="text-xs text-fg-subtle uppercase">
              <tr>
                <th className="py-2 pr-3 font-bold">Article</th>
                <th className="py-2 pr-3 text-right font-bold">Demandé</th>
                <th className="py-2 pr-3 text-right font-bold">Prix unitaire</th>
                <th className="py-2 pr-3 font-bold">{mode === 'amendement' ? 'Correction' : mode === 'decision' ? 'Accordé' : 'Total'}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {liste.lignes.map((l) => (
                <tr key={l.id} className="align-top">
                  <td className="py-2.5 pr-3">
                    <span className="font-bold text-fg">{l.designation}</span>
                    {l.justification ? <span className="block text-xs text-fg-subtle">{l.justification}</span> : null}
                  </td>
                  <td className="py-2.5 pr-3 text-right">{l.quantite_demandee}</td>
                  <td className="py-2.5 pr-3 text-right whitespace-nowrap">{formatFcfa(l.prix_unitaire)}</td>
                  <td className="py-2.5 pr-3">
                    {mode === 'decision' ? (
                      <div className="flex flex-col gap-1.5">
                        <Input
                          placeholder="ex. 2"
                          id={`accorde-${l.id}`}
                          type="number"
                          min={0}
                          max={l.quantite_demandee}
                          label={`Quantité accordée (${l.designation})`}
                          value={accordees[l.id] ?? ''}
                          onChange={(e) => {
                            setAccordees((a) => ({ ...a, [l.id]: e.target.value }))
                          }}
                        />
                        {Number(accordees[l.id] ?? 0) === 0 ? (
                          <Input
                            placeholder="ex. Article hors du périmètre du projet"
                            id={`refus-${l.id}`}
                            label="Motif du refus"
                            value={motifsRefus[l.id] ?? ''}
                            onChange={(e) => {
                              setMotifsRefus((m) => ({ ...m, [l.id]: e.target.value }))
                            }}
                            error={tente && !(motifsRefus[l.id] ?? '').trim() ? 'Motif obligatoire.' : undefined}
                          />
                        ) : null}
                      </div>
                    ) : mode === 'amendement' ? (
                      <div className="grid grid-cols-2 gap-2">
                        <Input
                          placeholder="ex. 3"
                          id={`am-q-${l.id}`}
                          type="number"
                          min={1}
                          label="Quantité"
                          value={amendes[l.id]?.quantite_demandee ?? ''}
                          onChange={(e) => {
                            setAmendes((a) => ({ ...a, [l.id]: { prix_unitaire: a[l.id]?.prix_unitaire ?? '', quantite_demandee: e.target.value } }))
                          }}
                        />
                        <Input
                          placeholder="ex. 12500"
                          id={`am-p-${l.id}`}
                          type="number"
                          min={0}
                          label="Prix unitaire"
                          value={amendes[l.id]?.prix_unitaire ?? ''}
                          onChange={(e) => {
                            setAmendes((a) => ({ ...a, [l.id]: { quantite_demandee: a[l.id]?.quantite_demandee ?? '', prix_unitaire: e.target.value } }))
                          }}
                        />
                      </div>
                    ) : (
                      <span className="font-bold">{formatFcfa(l.total)}</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </DefilementHorizontal>
        <p className="text-right text-sm text-fg-muted">
          Total demandé : <strong className="text-fg">{formatFcfa(liste.total_estime)}</strong>
          {mode === 'decision' ? (
            <>
              {' '}
              · accordé : <strong className="text-success">{formatFcfa(totalAccorde)}</strong>
            </>
          ) : null}
        </p>
        <Textarea
          placeholder="ex. Prix négocié chez le fournisseur habituel"
          id="csaf-texte"
          label={mode === 'rejet' ? 'Motif du rejet' : mode === 'amendement' ? "Motif de l'amendement" : 'Commentaire pour l’équipe (facultatif)'}
          value={texte}
          onChange={(e) => {
            setTexte(e.target.value)
          }}
          error={tente && mode !== 'decision' && texte.trim().length < 5 ? 'Motif obligatoire (5 caractères au moins).' : undefined}
        />
      </div>
    </Modal>
  )
}
