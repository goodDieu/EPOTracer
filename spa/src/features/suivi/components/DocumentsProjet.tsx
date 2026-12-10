import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, Handshake, FileText, MessageSquareText, Trash2, Upload } from 'lucide-react'
import { Alert, Badge, Button, ConfirmDialog, EmptyState, FileDropzone, Modal, Select, Textarea, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { entreprisesApi } from '@/features/entreprises/api'
import { documentsApi } from '../api'
import { ACCEPT_DOCUMENTS, formatTaille, TAILLE_MAX_MO, TYPES_DOCUMENT } from '../libelles'
import type { DocumentProjet } from '../types'

/** Livrables du projet : dépôt par l'équipe, téléchargement protégé, avis des encadrants sur les rapports. */
export function DocumentsProjet({
  projetId,
  peutDeposer,
  peutAviser,
  peutPartager = false,
  entreprise = false,
}: {
  projetId: string
  peutDeposer: boolean
  peutAviser: boolean
  peutPartager?: boolean
  entreprise?: boolean
}) {
  const documents = useQuery({
    queryKey: ['documents', projetId],
    queryFn: () => documentsApi.lister(projetId),
  })
  const [depot, setDepot] = useState(false)
  const [suppression, setSuppression] = useState<DocumentProjet | null>(null)
  const [avis, setAvis] = useState<DocumentProjet | null>(null)
  const toast = useToast()
  const client = useQueryClient()
  const partage = useMutation({
    mutationFn: (d: DocumentProjet) => (d.partage_entreprise ? entreprisesApi.retirerPartage(d.id) : entreprisesApi.partager(d.id)),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['documents', projetId] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const retrait = useMutation({
    mutationFn: (d: DocumentProjet) => documentsApi.supprimer(d.id),
    onSuccess: () => {
      toast.show('Document supprimé.', 'success')
      void client.invalidateQueries({ queryKey: ['documents', projetId] })
      setSuppression(null)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  return (
    <div className="flex flex-col gap-3">
      {peutDeposer ? (
        <div className="flex justify-end">
          <Button
            size="sm"
            icon={<Upload aria-hidden className="size-4" />}
            onClick={() => {
              setDepot(true)
            }}
          >
            {entreprise ? 'Partager un document avec l’équipe' : 'Déposer un document'}
          </Button>
        </div>
      ) : null}
      {documents.isPending ? (
        <ChargementPage compact label="Chargement…" />
      ) : documents.isError ? (
        <ErreurRequete compact erreur={documents.error} onRessayer={() => void documents.refetch()} />
      ) : !documents.data.length ? (
        <EmptyState icon={<FileText aria-hidden className="size-6" />} title="Aucun document déposé" description="Rapports, présentations, schémas et code source du projet." />
      ) : (
        <ul className="flex flex-col divide-y divide-border">
          {documents.data.map((d) => (
            <li key={d.id} className="flex flex-col gap-2 py-3">
              <div className="flex flex-wrap items-center gap-3">
                <FileText aria-hidden className="size-5 shrink-0 text-forest" />
                <div className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate font-bold text-fg">{d.nom}</span>
                  <span className="text-xs text-fg-subtle">
                    {formatTaille(d.taille)} · déposé par {d.depose_par ?? 'un auteur inconnu'} le {formatDateHeure(d.depose_le)}
                  </span>
                </div>
                <Badge tone={d.type.code === 'RAPPORT' ? 'primary' : 'neutral'}>{d.type.libelle}</Badge>
                <Button
                  size="sm"
                  variant="secondary"
                  icon={<Download aria-hidden className="size-4" />}
                  onClick={() =>
                    void documentsApi.telecharger(d).catch((e: unknown) => {
                      toast.show(messageErreur(e), 'error')
                    })
                  }
                >
                  Télécharger
                </Button>
                {peutAviser ? (
                  <Button
                    size="sm"
                    variant="secondary"
                    icon={<MessageSquareText aria-hidden className="size-4" />}
                    onClick={() => {
                      setAvis(d)
                    }}
                  >
                    {d.avis.some((a) => a.moi) ? 'Modifier mon avis' : 'Donner un avis'}
                  </Button>
                ) : null}
                {peutPartager ? (
                  <Button
                    size="sm"
                    variant={d.partage_entreprise ? 'secondary' : 'ghost'}
                    icon={<Handshake aria-hidden className="size-4" />}
                    onClick={() => {
                      partage.mutate(d)
                    }}
                  >
                    {d.partage_entreprise ? 'Retirer à l’entreprise' : 'Partager avec l’entreprise'}
                  </Button>
                ) : null}
                {d.supprimable ? (
                  <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Supprimer ${d.nom}`}
                    icon={<Trash2 aria-hidden className="size-4" />}
                    onClick={() => {
                      setSuppression(d)
                    }}
                  />
                ) : null}
              </div>
              {d.avis.map((a) => (
                <div key={a.enseignant} className="ml-8 rounded-lg bg-surface-muted px-3 py-2 text-[0.84rem]">
                  <p className="text-xs font-bold text-info">
                    Avis de {a.enseignant} · {formatDateHeure(a.date)}
                  </p>
                  <p className="whitespace-pre-line text-fg">{a.critique}</p>
                  {a.remarques ? <p className="text-fg-muted">Remarques : {a.remarques}</p> : null}
                  {a.suggestions ? <p className="text-fg-muted">Suggestions : {a.suggestions}</p> : null}
                </div>
              ))}
            </li>
          ))}
        </ul>
      )}
      {depot ? (
        <DepotModal
          entreprise={entreprise}
          projetId={projetId}
          onClose={() => {
            setDepot(false)
          }}
        />
      ) : null}
      {avis ? (
        <AvisModal
          document={avis}
          onClose={() => {
            setAvis(null)
          }}
        />
      ) : null}
      <ConfirmDialog
        open={suppression !== null}
        title="Supprimer le document"
        confirmLabel="Supprimer"
        icon={<Trash2 aria-hidden className="size-4" />}
        loading={retrait.isPending}
        onConfirm={() => {
          if (suppression) retrait.mutate(suppression)
        }}
        onClose={() => {
          setSuppression(null)
        }}
      >
        <p>
          Le document <strong>{suppression?.nom}</strong> sera définitivement retiré du projet.
        </p>
      </ConfirmDialog>
    </div>
  )
}

function DepotModal({ projetId, onClose, entreprise = false }: { projetId: string; onClose: () => void; entreprise?: boolean }) {
  const [type, setType] = useState('RAPPORT')
  const [fichier, setFichier] = useState<File | null>(null)
  const toast = useToast()
  const client = useQueryClient()
  const tropGros = fichier !== null && fichier.size > TAILLE_MAX_MO * 1024 * 1024
  const depot = useMutation({
    mutationFn: (f: File) => (entreprise ? entreprisesApi.deposerRessource(projetId, f) : documentsApi.deposer(projetId, type, f)),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['documents', projetId] })
      onClose()
    },
  })

  return (
    <Modal
      open
      title="Déposer un document"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={depot.isPending}
            disabled={!fichier || tropGros}
            icon={<Upload aria-hidden className="size-4" />}
            onClick={() => {
              if (fichier) depot.mutate(fichier)
            }}
          >
            Déposer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {depot.isError ? <Alert tone="danger">{messageErreur(depot.error)}</Alert> : null}
        {tropGros ? <Alert tone="danger">{`Le fichier dépasse ${TAILLE_MAX_MO} Mo.`}</Alert> : null}
        {entreprise ? (
          <p className="text-sm text-fg-muted">Spécifications, jeux de données, guides… Le document sera visible par l'équipe et son encadrement, qui seront prévenus.</p>
        ) : (
          <Select
            id="document-type"
            label="Type de document"
            options={TYPES_DOCUMENT}
            value={type}
            onChange={(e) => {
              setType(e.target.value)
            }}
          />
        )}
        <FileDropzone
          accept={ACCEPT_DOCUMENTS}
          label="Glissez le fichier ici ou cliquez pour le choisir"
          hint={`PDF, Word, PowerPoint, Excel, OpenDocument, image, texte ou archive ZIP, ${TAILLE_MAX_MO} Mo au plus.`}
          fichier={fichier}
          onFichier={setFichier}
        />
      </div>
    </Modal>
  )
}

function AvisModal({ document, onClose }: { document: DocumentProjet; onClose: () => void }) {
  const existant = document.avis.find((a) => a.moi)
  const [critique, setCritique] = useState(existant?.critique ?? '')
  const [remarques, setRemarques] = useState(existant?.remarques ?? '')
  const [suggestions, setSuggestions] = useState(existant?.suggestions ?? '')
  const [tente, setTente] = useState(false)
  const toast = useToast()
  const client = useQueryClient()
  const envoi = useMutation({
    mutationFn: () =>
      documentsApi.avis(document.id, {
        critique: critique.trim(),
        remarques: remarques.trim(),
        suggestions: suggestions.trim(),
      }),
    onSuccess: () => {
      toast.show("Avis enregistré : l'équipe est prévenue.", 'success')
      void client.invalidateQueries({ queryKey: ['documents'] })
      void client.invalidateQueries({ queryKey: ['rapports'] })
      onClose()
    },
  })

  return (
    <Modal
      open
      size="lg"
      title={`Avis sur ${document.nom}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={envoi.isPending}
            icon={<MessageSquareText aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (critique.trim().length >= 5) envoi.mutate()
            }}
          >
            Enregistrer l'avis
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <Textarea
          placeholder="ex. Structure claire, conclusion à étoffer"
          id="avis-critique"
          label="Critique"
          rows={5}
          value={critique}
          onChange={(e) => {
            setCritique(e.target.value)
          }}
          error={tente && critique.trim().length < 5 ? 'Rédigez votre critique (5 caractères au moins).' : undefined}
        />
        <Textarea
          placeholder="ex. Ajouter la bibliographie"
          id="avis-remarques"
          label="Remarques"
          value={remarques}
          onChange={(e) => {
            setRemarques(e.target.value)
          }}
        />
        <Textarea
          placeholder="ex. Illustrer les mesures par des graphiques"
          id="avis-suggestions"
          label="Suggestions"
          value={suggestions}
          onChange={(e) => {
            setSuggestions(e.target.value)
          }}
        />
      </div>
    </Modal>
  )
}
