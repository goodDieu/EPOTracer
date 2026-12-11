import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Building2, CircleCheck, CircleX, Copy, Download, FileJson, FileSpreadsheet, FileText, ScanSearch, TriangleAlert } from 'lucide-react'
import { Alert, Badge, Button, FileDropzone, Modal, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { telecharger } from '@/lib/api'
import { cn } from '@/lib/cn'
import { adminApi } from '../api'
import type { AnalyseImport, StatutLigneImport } from '../types'
import { NON_RENSEIGNE } from '@/lib/format'

interface ImportListeModalProps {
  open: boolean
  onClose: () => void
}

const STATUTS: Record<StatutLigneImport, { libelle: string; ton: 'success' | 'neutral' | 'warning' | 'danger' }> = {
  NOUVEAU: { libelle: 'Sera ajouté', ton: 'success' },
  DEJA_PRESENT: { libelle: 'Déjà présent', ton: 'neutral' },
  DOUBLON: { libelle: 'Doublon', ton: 'warning' },
  CONFLIT: { libelle: 'Conflit', ton: 'danger' },
  INVALIDE: { libelle: 'Invalide', ton: 'danger' },
}

const MODELES = [
  { format: 'xlsx', libelle: 'Excel', icone: FileSpreadsheet },
  { format: 'csv', libelle: 'CSV', icone: FileText },
  { format: 'json', libelle: 'JSON', icone: FileJson },
] as const

/**
 * Import de la liste officielle en deux temps : le fichier est d'abord analysé,
 * l'administrateur vérifie l'aperçu, puis confirme. Rien n'est enregistré avant.
 */
export function ImportListeModal({ open, onClose }: ImportListeModalProps) {
  const toast = useToast()
  const client = useQueryClient()
  const [fichier, setFichier] = useState<File | null>(null)
  const [analyse, setAnalyse] = useState<AnalyseImport | null>(null)
  const [filtre, setFiltre] = useState<'tous' | 'problemes'>('problemes')

  const fermer = () => {
    if (analyse) void adminApi.listeOfficielle.annuler(analyse.id).catch(() => undefined)
    setFichier(null)
    setAnalyse(null)
    onClose()
  }

  const analyser = useMutation({
    mutationFn: (f: File) => adminApi.listeOfficielle.analyser(f),
    onSuccess: (resultat) => {
      setAnalyse(resultat)
      setFiltre(resultat.resume.nouveaux === resultat.resume.total ? 'tous' : 'problemes')
    },
  })

  const confirmer = useMutation({
    mutationFn: (id: string) => adminApi.listeOfficielle.confirmer(id),
    onSuccess: (reponse) => {
      toast.show(reponse.message ?? 'Import terminé.', 'success')
      void client.invalidateQueries({ queryKey: ['admin'] })
      void client.invalidateQueries({ queryKey: ['references'] })
      setFichier(null)
      setAnalyse(null)
      onClose()
    },
  })

  const telechargerModele = (format: string) => {
    telecharger(`/admin/etudiants-autorises/modeles/${format}`, `modele-liste-etudiants.${format}`).catch((e: unknown) => {
      toast.show(messageErreur(e), 'error')
    })
  }

  const lignes = analyse?.lignes.filter((l) => filtre === 'tous' || l.statut !== 'NOUVEAU') ?? []
  const r = analyse?.resume

  return (
    <Modal
      open={open}
      size="xl"
      title={analyse ? 'Vérifier avant d’importer' : 'Importer la liste officielle'}
      onClose={fermer}
      footer={
        analyse ? (
          <>
            <Button
              variant="secondary"
              icon={<ArrowLeft aria-hidden className="size-4" />}
              onClick={() => {
                void adminApi.listeOfficielle.annuler(analyse.id).catch(() => undefined)
                setAnalyse(null)
              }}
            >
              Choisir un autre fichier
            </Button>
            <Button
              disabled={!r || r.nouveaux === 0}
              loading={confirmer.isPending}
              icon={<CircleCheck aria-hidden className="size-4" />}
              onClick={() => {
                confirmer.mutate(analyse.id)
              }}
            >
              {r && r.nouveaux > 0 ? `Importer ${r.nouveaux} étudiant${r.nouveaux > 1 ? 's' : ''}` : 'Rien à importer'}
            </Button>
          </>
        ) : (
          <>
            <Button variant="secondary" onClick={fermer}>
              Annuler
            </Button>
            <Button
              disabled={!fichier}
              loading={analyser.isPending}
              icon={<ScanSearch aria-hidden className="size-4" />}
              onClick={() => {
                if (fichier) analyser.mutate(fichier)
              }}
            >
              Analyser le fichier
            </Button>
          </>
        )
      }
    >
      {!analyse ? (
        <div className="flex flex-col gap-5">
          <p className="text-sm text-fg-muted">
            Déposez le fichier transmis par la scolarité. Chaque ligne doit contenir l'institut, le département, la filière, la classe, l'INE et l'adresse e-mail de l'étudiant. Un même nom de classe peut exister dans plusieurs filières : la filière permet de la retrouver. Vous verrez un aperçu avant tout
            enregistrement.
          </p>
          <FileDropzone
            accept=".json,.csv,.xlsx,application/json,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
            label="Glissez le fichier ici ou cliquez pour le choisir"
            hint="Formats acceptés : Excel (.xlsx), CSV ou JSON · 5 Mo au plus"
            fichier={fichier}
            onFichier={(f) => {
              setFichier(f)
              analyser.reset()
            }}
            disabled={analyser.isPending}
          />
          {analyser.isError ? <Alert tone="danger">{messageErreur(analyser.error)}</Alert> : null}
          <div className="flex flex-col gap-2 rounded-xl border border-border p-4">
            <p className="text-sm font-medium text-fg">Pas encore de fichier ? Partez d'un modèle :</p>
            <div className="flex flex-wrap gap-2">
              {MODELES.map(({ format, libelle, icone: Icone }) => (
                <Button
                  key={format}
                  variant="secondary"
                  size="sm"
                  icon={<Download aria-hidden className="size-4" />}
                  onClick={() => {
                    telechargerModele(format)
                  }}
                >
                  <Icone aria-hidden className="size-4" />
                  Modèle {libelle}
                </Button>
              ))}
            </div>
          </div>
        </div>
      ) : r ? (
        <div className="flex flex-col gap-5">
          <p className="text-sm text-fg-muted">
            Fichier <strong className="text-fg">{analyse.nom_fichier}</strong> · {r.total} ligne{r.total > 1 ? 's' : ''} lue{r.total > 1 ? 's' : ''}.
          </p>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
            <Compteur valeur={r.nouveaux} libelle="À ajouter" icone={<CircleCheck aria-hidden className="size-4" />} ton="text-emerald-700 dark:text-emerald-300" />
            <Compteur valeur={r.deja_presents} libelle="Déjà présents" icone={<Copy aria-hidden className="size-4" />} ton="text-fg-muted" />
            <Compteur valeur={r.doublons} libelle="Doublons" icone={<Copy aria-hidden className="size-4" />} ton="text-amber-700 dark:text-amber-300" />
            <Compteur valeur={r.conflits} libelle="Conflits" icone={<TriangleAlert aria-hidden className="size-4" />} ton="text-red-700 dark:text-red-300" />
            <Compteur valeur={r.invalides} libelle="Invalides" icone={<CircleX aria-hidden className="size-4" />} ton="text-red-700 dark:text-red-300" />
          </div>

          {r.departements_a_creer.length + r.filieres_a_creer.length + r.classes_a_creer.length + r.instituts_a_creer.length > 0 ? (
            <Alert tone="info" title="Seront créés automatiquement">
              <ul className="mt-1 flex flex-col gap-0.5">
                {r.instituts_a_creer.length ? <li>Institut(s) : {r.instituts_a_creer.join(', ')}</li> : null}
                {r.departements_a_creer.length ? <li>Département(s) : {r.departements_a_creer.join(', ')}</li> : null}
                {r.filieres_a_creer.length ? <li>Filière(s) : {r.filieres_a_creer.map((f) => `${f.filiere} (${f.departement})`).join(', ')}</li> : null}
                {r.classes_a_creer.length ? <li>Classe(s) : {r.classes_a_creer.map((c) => `${c.classe} (${c.filiere}, ${c.departement})`).join(', ')}</li> : null}
              </ul>
            </Alert>
          ) : null}

          {r.nouveaux === 0 ? <Alert tone="warning">Aucune ligne nouvelle : la liste officielle contient déjà tous ces étudiants, ou les lignes sont à corriger.</Alert> : null}
          {confirmer.isError ? <Alert tone="danger">{messageErreur(confirmer.error)}</Alert> : null}

          <div className="flex items-center gap-2 text-sm">
            <span className="text-fg-muted">Afficher :</span>
            {(['problemes', 'tous'] as const).map((f) => (
              <button
                key={f}
                type="button"
                aria-pressed={filtre === f}
                onClick={() => {
                  setFiltre(f)
                }}
                className={cn('rounded-full px-3 py-1', filtre === f ? 'bg-forest text-on-primary' : 'bg-surface-muted text-fg')}
              >
                {f === 'problemes' ? 'Lignes à vérifier' : 'Toutes les lignes'}
              </button>
            ))}
          </div>

          {lignes.length === 0 ? (
            <p className="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">Aucune ligne à vérifier : tout est prêt.</p>
          ) : (
            <div className="max-h-80 overflow-auto rounded-lg border border-border">
              <table className="w-full min-w-[44rem] text-left text-sm">
                <caption className="sr-only">Aperçu des lignes du fichier</caption>
                <thead className="sticky top-0 bg-surface-muted text-xs text-fg-muted uppercase">
                  <tr>
                    <th scope="col" className="px-3 py-2">
                      Ligne
                    </th>
                    <th scope="col" className="px-3 py-2">
                      INE
                    </th>
                    <th scope="col" className="px-3 py-2">
                      E-mail
                    </th>
                    <th scope="col" className="px-3 py-2">
                      <Building2 aria-hidden className="inline size-3.5" /> Département · filière · classe
                    </th>
                    <th scope="col" className="px-3 py-2">
                      Résultat
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {lignes.map((l) => (
                    <tr key={l.ligne}>
                      <td className="px-3 py-2 text-fg-muted">{l.ligne}</td>
                      <td className="px-3 py-2 font-mono text-xs">{l.ine || NON_RENSEIGNE}</td>
                      <td className="px-3 py-2">{l.email || NON_RENSEIGNE}</td>
                      <td className="px-3 py-2">{[l.departement, l.filiere, l.classe].filter(Boolean).join(' · ') || NON_RENSEIGNE}</td>
                      <td className="px-3 py-2">
                        <div className="flex flex-col items-start gap-0.5">
                          <Badge tone={STATUTS[l.statut].ton}>{STATUTS[l.statut].libelle}</Badge>
                          {l.message ? <span className="text-xs text-fg-muted">{l.message}</span> : null}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      ) : null}
    </Modal>
  )
}

function Compteur({ valeur, libelle, icone, ton }: { valeur: number; libelle: string; icone: React.ReactNode; ton: string }) {
  return (
    <div className="flex flex-col gap-1 rounded-xl border border-border p-3">
      <span className={cn('flex items-center gap-1.5 text-xs font-medium', ton)}>
        {icone}
        {libelle}
      </span>
      <span className="text-xl font-semibold text-fg">{valeur}</span>
    </div>
  )
}
