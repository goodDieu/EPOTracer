import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, CircleAlert, Copy, Download, FileUp, Upload } from 'lucide-react'
import { Alert, Badge, Button, FileDropzone, Modal, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { anterieursApi } from '../api'
import type { AnalyseImport } from '../types'

const TONS = { VALIDE: 'success', ERREUR: 'danger', DOUBLON: 'warning' } as const
const LIBELLES = { VALIDE: 'Valide', ERREUR: 'Erreur', DOUBLON: 'Doublon' } as const

/**
 * Import en masse des projets antérieurs, comme la liste officielle : modèle à télécharger,
 * aperçu ligne par ligne (erreurs et doublons), puis création des fiches valides en brouillon.
 */
export function ImportArchivesModal({ onClose }: { onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [fichier, setFichier] = useState<File | null>(null)
  const [analyse, setAnalyse] = useState<AnalyseImport | null>(null)
  const analyser = useMutation({
    mutationFn: (f: File) => anterieursApi.analyser(f),
    onSuccess: setAnalyse,
  })
  const confirmer = useMutation({
    mutationFn: (id: string) => anterieursApi.confirmer(id),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['projets-archives'] })
      onClose()
    },
  })

  return (
    <Modal open size="xl" title="Importer des projets antérieurs" onClose={onClose}>
      <div className="flex flex-col gap-4">
        {!analyse ? (
          <>
            <p className="text-[0.88rem] text-fg-muted">
              Une ligne par projet. Obligatoire : titre, année (2022-2023), département, filière (déjà créée dans ce département) et résumé. Plusieurs étudiants, encadrants, mots clés ou liens se séparent par « ; ». Les fiches sont
              créées en brouillon : vous les complétez puis les publiez.
            </p>
            <div className="flex flex-wrap gap-2" aria-label="Modèles à télécharger">
              {(['xlsx', 'csv', 'json'] as const).map((f) => (
                <Button key={f} size="sm" variant="secondary" icon={<Download aria-hidden className="size-4" />} onClick={() => void anterieursApi.modele(f)}>
                  Modèle {f === 'xlsx' ? 'Excel' : f.toUpperCase()}
                </Button>
              ))}
            </div>
            <FileDropzone accept=".xlsx,.csv,.json" label="Choisir le fichier à importer" hint="Excel, CSV ou JSON · 5 Mo au plus" fichier={fichier} onFichier={setFichier} />
            {analyser.isError ? <Alert tone="danger">{messageErreur(analyser.error)}</Alert> : null}
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={onClose}>
                Annuler
              </Button>
              <Button
                disabled={!fichier}
                loading={analyser.isPending}
                icon={<FileUp aria-hidden className="size-4" />}
                onClick={() => {
                  if (fichier) analyser.mutate(fichier)
                }}
              >
                Analyser le fichier
              </Button>
            </div>
          </>
        ) : (
          <>
            <div className="flex flex-wrap gap-2" role="status">
              <Badge tone="success" icon={<CheckCircle2 aria-hidden className="size-3.5" />}>
                {analyse.resume.valides} valide(s)
              </Badge>
              <Badge tone="danger" icon={<CircleAlert aria-hidden className="size-3.5" />}>
                {analyse.resume.erreurs} erreur(s)
              </Badge>
              <Badge tone="warning" icon={<Copy aria-hidden className="size-3.5" />}>
                {analyse.resume.doublons} doublon(s)
              </Badge>
              <span className="text-xs text-fg-muted">
                {analyse.nom_fichier} · {analyse.resume.total} ligne(s)
              </span>
            </div>
            <div className="max-h-[50vh] overflow-auto rounded-xl border border-border">
              <table className="w-full text-left text-[0.84rem]">
                <caption className="sr-only">Aperçu de l'import</caption>
                <thead className="sticky top-0 bg-surface-soft text-xs text-fg-muted uppercase">
                  <tr>
                    <th scope="col" className="px-3 py-2">
                      Ligne
                    </th>
                    <th scope="col" className="px-3 py-2">
                      Projet
                    </th>
                    <th scope="col" className="px-3 py-2">
                      Statut
                    </th>
                    <th scope="col" className="px-3 py-2">
                      Détail
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {analyse.lignes.map((l) => (
                    <tr key={l.ligne}>
                      <td className="px-3 py-2 font-mono text-xs">{l.ligne}</td>
                      <td className="px-3 py-2">
                        <span className="block font-semibold text-fg">{l.titre || 'Sans titre'}</span>
                        <span className="text-xs text-fg-muted">{[l.annee, l.departement, l.filiere].filter(Boolean).join(' · ')}</span>
                      </td>
                      <td className="px-3 py-2">
                        <Badge tone={TONS[l.statut]}>{LIBELLES[l.statut]}</Badge>
                      </td>
                      <td className="px-3 py-2 text-xs text-fg-muted">{l.erreurs.join(' ; ')}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {analyse.resume.valides === 0 ? <Alert tone="warning">Aucune ligne valide : corrigez le fichier puis analysez-le de nouveau.</Alert> : null}
            {confirmer.isError ? <Alert tone="danger">{messageErreur(confirmer.error)}</Alert> : null}
            <div className="flex flex-wrap justify-end gap-2">
              <Button
                variant="secondary"
                onClick={() => {
                  setAnalyse(null)
                  setFichier(null)
                }}
              >
                Changer de fichier
              </Button>
              <Button
                disabled={analyse.resume.valides === 0}
                loading={confirmer.isPending}
                icon={<Upload aria-hidden className="size-4" />}
                onClick={() => {
                  confirmer.mutate(analyse.id)
                }}
              >
                Créer {analyse.resume.valides} fiche(s) en brouillon
              </Button>
            </div>
          </>
        )}
      </div>
    </Modal>
  )
}
