import { useState } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Save, Send, ShoppingCart, Trash2 } from 'lucide-react'
import { useForm, useWatch } from 'react-hook-form'
import { z } from 'zod'
import { Alert, Badge, Button, ConfirmDialog, IconButton, Input, Modal, Textarea, useToast, DefilementHorizontal } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import { formatDateHeure, formatFcfa } from '@/lib/format'
import { achatsApi } from '../api'
import { TON_LIGNE, TON_LISTE } from '../statut'
import type { LigneAchat, ListeAchat } from '../types'

const schema = z.object({
  designation: z.string().trim().min(2, 'Décrivez l’article.').max(255),
  quantite_demandee: z.coerce.number<string | number>().int('Nombre entier.').min(1, 'Au moins 1.').max(100000),
  prix_unitaire: z.coerce.number<string | number>({ error: 'Le prix unitaire est obligatoire.' }).int('Montant entier en FCFA.').min(0, 'Montant positif.'),
  justification: z.string().max(2000),
})
type Valeurs = z.infer<typeof schema>

/** Une liste d'achat : lignes (prix unitaire × quantité = total de ligne), total de la liste, décisions du CSAF. */
export function ListeAchatEditeur({ liste }: { liste: ListeAchat }) {
  const toast = useToast()
  const client = useQueryClient()
  const [edition, setEdition] = useState<LigneAchat | 'nouvelle' | null>(null)
  const [confirmation, setConfirmation] = useState<'soumettre' | 'supprimer' | null>(null)
  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['listes-achat'] })
    void client.invalidateQueries({ queryKey: ['budget'] })
    void client.invalidateQueries({ queryKey: ['projet'] })
  }
  const action = useMutation({
    mutationFn: async (type: 'soumettre' | 'supprimer' | { retirer: string }) => {
      if (type === 'soumettre') return (await achatsApi.soumettre(liste.id)).message
      if (type === 'supprimer') return (await achatsApi.supprimer(liste.id)).message
      return (await achatsApi.supprimerLigne(type.retirer)).message
    },
    onSuccess: (message) => {
      toast.show(message, 'success')
      rafraichir()
      setConfirmation(null)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
      setConfirmation(null)
    },
  })
  const modifiable = liste.permissions.modifier
  const decidee = ['VALIDEE', 'AJUSTEE'].includes(liste.statut.code)

  return (
    <article aria-label={`Liste d'achat version ${liste.version}`} className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-5 shadow-card">
      <header className="flex flex-wrap items-start gap-3">
        <span className="grid size-10 shrink-0 place-items-center rounded-[10px] bg-forest-soft text-forest">
          <ShoppingCart aria-hidden className="size-5" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col">
          <h3 className="font-extrabold text-fg">
            Liste {liste.type.libelle.toLowerCase()} · version {liste.version}
          </h3>
          <p className="text-xs text-fg-subtle">
            {liste.redacteur ? `Rédigée par ${liste.redacteur}` : ''}
            {liste.soumise_le ? ` · soumise le ${formatDateHeure(liste.soumise_le)}` : ''}
            {liste.decidee_le ? ` · décision le ${formatDateHeure(liste.decidee_le)}${liste.agent ? ` (${liste.agent})` : ''}` : ''}
          </p>
        </div>
        <Badge tone={TON_LISTE[liste.statut.code]}>{liste.statut.libelle}</Badge>
        {liste.transmise ? <Badge tone="info">Transmise au laboratoire</Badge> : null}
      </header>

      {liste.motif_rejet ? (
        <Alert tone="danger" title="Motif du rejet">
          {liste.motif_rejet}
        </Alert>
      ) : null}
      {liste.commentaire_csaf ? (
        <Alert tone="info" title="Commentaire du CSAF">
          {liste.commentaire_csaf}
        </Alert>
      ) : null}
      {liste.amendements.length ? (
        <Alert tone="warning" title="Liste amendée par le CSAF">
          {liste.amendements.map((a) => `${a.motif} (${formatDateHeure(a.date)})`).join(' · ')}
        </Alert>
      ) : null}

      <DefilementHorizontal etiquette="Lignes de la liste d’achat">
        <table className="w-full min-w-[640px] text-left text-sm">
          <caption className="sr-only">Articles de la liste</caption>
          <thead className="text-xs text-fg-subtle uppercase">
            <tr>
              <th className="py-2 pr-3 font-bold">Article</th>
              <th className="py-2 pr-3 text-right font-bold">Quantité</th>
              <th className="py-2 pr-3 text-right font-bold">Prix unitaire</th>
              <th className="py-2 pr-3 text-right font-bold">Total</th>
              {decidee || liste.statut.code === 'REJETEE' ? <th className="py-2 pr-3 font-bold">Décision</th> : null}
              {modifiable ? <th className="py-2 text-right font-bold">Actions</th> : null}
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {liste.lignes.map((l) => (
              <tr key={l.id}>
                <td className="py-2.5 pr-3">
                  <span className="font-bold text-fg">{l.designation}</span>
                  {l.justification ? <span className="block text-xs text-fg-subtle">{l.justification}</span> : null}
                </td>
                <td className="py-2.5 pr-3 text-right">
                  {l.quantite_accordee !== null && l.quantite_accordee !== l.quantite_demandee ? (
                    <>
                      <s className="text-fg-subtle">{l.quantite_demandee}</s> {l.quantite_accordee}
                    </>
                  ) : (
                    l.quantite_demandee
                  )}
                </td>
                <td className="py-2.5 pr-3 text-right whitespace-nowrap">{formatFcfa(l.prix_unitaire)}</td>
                <td className="py-2.5 pr-3 text-right font-bold whitespace-nowrap">{formatFcfa(l.total_accorde ?? l.total)}</td>
                {decidee || liste.statut.code === 'REJETEE' ? (
                  <td className="py-2.5 pr-3">
                    <Badge tone={TON_LIGNE[l.statut.code]}>{l.statut.libelle}</Badge>
                    {l.motif_refus ? <span className="block text-xs text-fg-subtle">{l.motif_refus}</span> : null}
                  </td>
                ) : null}
                {modifiable ? (
                  <td className="py-2.5 text-right whitespace-nowrap">
                    <IconButton
                      label={`Modifier ${l.designation}`}
                      onClick={() => {
                        setEdition(l)
                      }}
                    >
                      <Pencil aria-hidden className="size-4" />
                    </IconButton>
                    <IconButton
                      label={`Retirer ${l.designation}`}
                      onClick={() => {
                        action.mutate({ retirer: l.id })
                      }}
                    >
                      <Trash2 aria-hidden className="size-4" />
                    </IconButton>
                  </td>
                ) : null}
              </tr>
            ))}
            {liste.lignes.length === 0 ? (
              <tr>
                <td colSpan={6} className="py-6 text-center text-fg-subtle">
                  Aucun article pour l'instant.
                </td>
              </tr>
            ) : null}
          </tbody>
          <tfoot>
            <tr className="border-t-2 border-border">
              <td colSpan={3} className="py-2.5 pr-3 text-right font-bold text-fg-muted">
                Total de la liste
              </td>
              <td className="py-2.5 pr-3 text-right text-base font-extrabold whitespace-nowrap text-fg">{formatFcfa(liste.total_estime)}</td>
            </tr>
            {liste.total_valide !== null ? (
              <tr>
                <td colSpan={3} className="py-1 pr-3 text-right font-bold text-success">
                  Montant accordé
                </td>
                <td className="py-1 pr-3 text-right font-extrabold whitespace-nowrap text-success">{formatFcfa(liste.total_valide)}</td>
              </tr>
            ) : null}
          </tfoot>
        </table>
      </DefilementHorizontal>

      {modifiable ? (
        <div className="flex flex-wrap justify-end gap-2">
          <Button
            variant="ghost"
            icon={<Trash2 aria-hidden className="size-4" />}
            onClick={() => {
              setConfirmation('supprimer')
            }}
          >
            Supprimer le brouillon
          </Button>
          <Button
            variant="secondary"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setEdition('nouvelle')
            }}
          >
            Ajouter un article
          </Button>
          <Button
            icon={<Send aria-hidden className="size-4" />}
            disabled={liste.lignes.length === 0}
            onClick={() => {
              setConfirmation('soumettre')
            }}
          >
            Soumettre au CSAF
          </Button>
        </div>
      ) : null}

      {edition ? (
        <LigneModal
          liste={liste}
          ligne={edition === 'nouvelle' ? null : edition}
          onClose={() => {
            setEdition(null)
          }}
        />
      ) : null}
      <ConfirmDialog
        open={confirmation !== null}
        danger={confirmation === 'supprimer'}
        title={confirmation === 'soumettre' ? 'Soumettre la liste au CSAF' : 'Supprimer le brouillon'}
        confirmLabel={confirmation === 'soumettre' ? 'Soumettre' : 'Supprimer'}
        icon={confirmation === 'soumettre' ? <Send aria-hidden className="size-4" /> : <Trash2 aria-hidden className="size-4" />}
        loading={action.isPending}
        onConfirm={() => {
          if (confirmation) action.mutate(confirmation)
        }}
        onClose={() => {
          setConfirmation(null)
        }}
      >
        {confirmation === 'soumettre' ? (
          <p>
            La liste ({liste.lignes.length} article{liste.lignes.length > 1 ? 's' : ''}, {formatFcfa(liste.total_estime)}) ne pourra plus être modifiée par l'équipe.
          </p>
        ) : (
          <p>Le brouillon et ses articles seront supprimés.</p>
        )}
      </ConfirmDialog>
    </article>
  )
}

function LigneModal({ liste, ligne, onClose }: { liste: ListeAchat; ligne: LigneAchat | null; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const {
    register,
    handleSubmit,
    setError,
    control,
    formState: { errors },
  } = useForm<z.input<typeof schema>, unknown, Valeurs>({
    resolver: zodResolver(schema),
    defaultValues: { designation: ligne?.designation ?? '', quantite_demandee: ligne?.quantite_demandee ?? 1, prix_unitaire: ligne?.prix_unitaire ?? '', justification: ligne?.justification ?? '' },
  })
  const enregistrement = useMutation({
    mutationFn: (v: Valeurs) => (ligne ? achatsApi.modifierLigne(ligne.id, v) : achatsApi.ajouterLigne(liste.id, v)),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['listes-achat'] })
      onClose()
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['designation', 'quantite_demandee', 'prix_unitaire', 'justification'])
    },
  })
  const [quantite, prix] = useWatch({ control, name: ['quantite_demandee', 'prix_unitaire'] })
  const total = Number(quantite) * Number(prix)

  return (
    <Modal
      open
      title={ligne ? `Modifier ${ligne.designation}` : 'Ajouter un article'}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" form="formulaire-ligne" loading={enregistrement.isPending} icon={<Save aria-hidden className="size-4" />}>
            Enregistrer
          </Button>
        </>
      }
    >
      <form
        id="formulaire-ligne"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          enregistrement.mutate(v)
        })}
      >
        {enregistrement.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
        <Input id="ligne-designation" label="Article" placeholder="Capteur de courant INA219" error={errors.designation?.message} {...register('designation')} />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input placeholder="ex. 2" id="ligne-quantite" type="number" min={1} label="Quantité" error={errors.quantite_demandee?.message} {...register('quantite_demandee')} />
          <Input placeholder="ex. 15000" id="ligne-prix" type="number" min={0} label="Prix unitaire (FCFA)" error={errors.prix_unitaire?.message} {...register('prix_unitaire')} />
        </div>
        <p className="text-sm text-fg-muted">
          Total de la ligne : <strong className="text-fg">{formatFcfa(Number.isFinite(total) ? total : 0)}</strong>
        </p>
        <Textarea
          placeholder="ex. Mesure de l'ensoleillement du panneau"
          id="ligne-justification"
          label="Justification"
          hint="À quoi sert cet article dans le projet ?"
          {...register('justification')}
        />
      </form>
    </Modal>
  )
}
