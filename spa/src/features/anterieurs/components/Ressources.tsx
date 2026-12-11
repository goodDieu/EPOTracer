import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Download, ExternalLink, FileText, Link2, Paperclip, Plus, Trash2 } from 'lucide-react'
import { Alert, Button, EmptyState, FileDropzone, Input, Modal, Tabs, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { anterieursApi } from '../api'
import type { Ressource } from '../types'

const ACCEPTES = 'application/pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.odt,.odp,.ods,image/*,.txt,.zip'

function taille(octets: number | null): string {
  if (!octets) return ''
  return octets > 1_048_576 ? `${(octets / 1_048_576).toFixed(1).replace('.', ',')} Mo` : `${Math.max(1, Math.round(octets / 1024))} Ko`
}

interface Props {
  ressources: Ressource[]
  peutAjouter: boolean
  ajouter: (libelle: string, fichier: File | null, url: string) => Promise<Ressource>
  onChange: () => void
}

/** Ressources d'un projet antérieur : fichiers privés (rapport, schémas, photos) et liens (code source, vidéo). */
export function Ressources({ ressources, peutAjouter, ajouter, onChange }: Props) {
  const toast = useToast()
  const [ouvert, setOuvert] = useState(false)
  const suppression = useMutation({
    mutationFn: (id: string) => anterieursApi.supprimerRessource(id),
    onSuccess: () => {
      toast.show('Ressource supprimée.', 'success')
      onChange()
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  return (
    <div className="flex flex-col gap-3">
      {ressources.length === 0 ? (
        <EmptyState icon={<Paperclip aria-hidden className="size-6" />} title="Aucune ressource" description="Rapport, schémas, présentation, photos, lien vers le code source ou une vidéo." />
      ) : (
        <ul className="divide-y divide-border rounded-xl border border-border">
          {ressources.map((r) => (
            <li key={r.id} className="flex flex-wrap items-center gap-3 px-3 py-2.5">
              <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-forest-soft text-forest">
                {r.type === 'LIEN' ? <Link2 aria-hidden className="size-4" /> : <FileText aria-hidden className="size-4" />}
              </span>
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[0.88rem] font-semibold text-fg">{r.libelle}</span>
                <span className="block text-xs text-fg-muted">
                  {[r.type === 'LIEN' ? r.url : taille(r.taille_octets), r.ajoute_par, formatDateHeure(r.ajoute_le)].filter(Boolean).join(' · ')}
                </span>
              </span>
              {r.type === 'LIEN' && r.url ? (
                <a
                  href={r.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border px-3 text-[0.84rem] font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
                >
                  <ExternalLink aria-hidden className="size-4" /> Ouvrir
                </a>
              ) : (
                <Button size="sm" variant="secondary" icon={<Download aria-hidden className="size-4" />} onClick={() => void anterieursApi.telechargerRessource(r)}>
                  Télécharger
                </Button>
              )}
              {r.supprimable ? (
                <Button
                  size="sm"
                  variant="ghost"
                  aria-label={`Supprimer « ${r.libelle} »`}
                  icon={<Trash2 aria-hidden className="size-4" />}
                  loading={suppression.isPending && suppression.variables === r.id}
                  onClick={() => {
                    suppression.mutate(r.id)
                  }}
                />
              ) : null}
            </li>
          ))}
        </ul>
      )}
      {peutAjouter ? (
        <div>
          <Button
            variant="secondary"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setOuvert(true)
            }}
          >
            Ajouter une ressource
          </Button>
        </div>
      ) : null}
      {ouvert ? (
        <AjoutRessource
          ajouter={ajouter}
          onClose={() => {
            setOuvert(false)
          }}
          onAjoute={() => {
            setOuvert(false)
            toast.show('Ressource ajoutée.', 'success')
            onChange()
          }}
        />
      ) : null}
    </div>
  )
}

function AjoutRessource({ ajouter, onClose, onAjoute }: { ajouter: Props['ajouter']; onClose: () => void; onAjoute: () => void }) {
  const [mode, setMode] = useState<'fichier' | 'lien'>('fichier')
  const [libelle, setLibelle] = useState('')
  const [fichier, setFichier] = useState<File | null>(null)
  const [url, setUrl] = useState('')
  const envoi = useMutation({ mutationFn: () => ajouter(libelle.trim(), mode === 'fichier' ? fichier : null, url.trim()), onSuccess: onAjoute })
  const pret = libelle.trim() !== '' && (mode === 'fichier' ? fichier !== null : url.trim() !== '')

  return (
    <Modal open title="Ajouter une ressource" onClose={onClose}>
      <form
        className="flex flex-col gap-4"
        onSubmit={(e) => {
          e.preventDefault()
          if (pret) envoi.mutate()
        }}
      >
        <Tabs
          label="Type de ressource"
          actif={mode}
          onChange={setMode}
          onglets={[
            { cle: 'fichier', libelle: 'Fichier', icone: <FileText aria-hidden className="size-4" /> },
            { cle: 'lien', libelle: 'Lien', icone: <Link2 aria-hidden className="size-4" /> },
          ]}
        />
        <Input
          id="ressource-libelle"
          label="Intitulé"
          placeholder={mode === 'fichier' ? 'ex. Rapport final' : 'ex. Code source sur GitHub'}
          value={libelle}
          onChange={(e) => {
            setLibelle(e.target.value)
          }}
        />
        {mode === 'fichier' ? (
          <FileDropzone accept={ACCEPTES} label="Choisir un fichier" hint="PDF, Word, PowerPoint, Excel, image, texte ou archive ZIP, 20 Mo au plus" fichier={fichier} onFichier={setFichier} />
        ) : (
          <Input
            id="ressource-url"
            type="url"
            label="Adresse"
            placeholder="https://github.com/…"
            value={url}
            onChange={(e) => {
              setUrl(e.target.value)
            }}
          />
        )}
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" disabled={!pret} loading={envoi.isPending} icon={<Plus aria-hidden className="size-4" />}>
            Ajouter
          </Button>
        </div>
      </form>
    </Modal>
  )
}
