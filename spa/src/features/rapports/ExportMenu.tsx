import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { FileDown, FileSpreadsheet, FileText, Sheet } from 'lucide-react'
import { Button, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { rapportsApi, type FormatExport } from './api'

const FORMATS: { format: FormatExport; libelle: string; icone: React.ReactNode }[] = [
  { format: 'xlsx', libelle: 'Excel', icone: <FileSpreadsheet aria-hidden className="size-4" /> },
  { format: 'pdf', libelle: 'PDF', icone: <FileText aria-hidden className="size-4" /> },
  { format: 'csv', libelle: 'CSV', icone: <Sheet aria-hidden className="size-4" /> },
]

/** Exporter la liste affichée (périmètre de l'utilisateur) ; les gros volumes sont préparés en tâche de fond. */
export function ExportMenu({ type, libelle = 'Exporter' }: { type: string; libelle?: string }) {
  const [ouvert, setOuvert] = useState(false)
  const toast = useToast()
  const client = useQueryClient()
  const creation = useMutation({
    mutationFn: async (format: FormatExport) => {
      const r = await rapportsApi.creer(type, format)
      if (r.data.statut.code === 'PRET') await rapportsApi.telecharger(r.data)
      return r
    },
    onSuccess: (r) => {
      toast.show(r.data.statut.code === 'PRET' ? `${r.data.type.libelle} : ${r.data.lignes ?? 0} ligne(s) exportée(s).` : r.message, r.data.statut.code === 'PRET' ? 'success' : 'info')
      void client.invalidateQueries({ queryKey: ['exports'] })
      setOuvert(false)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  return (
    <div className="relative">
      <Button
        variant="secondary"
        icon={<FileDown aria-hidden className="size-4" />}
        aria-expanded={ouvert}
        aria-haspopup="menu"
        loading={creation.isPending}
        onClick={() => {
          setOuvert((o) => !o)
        }}
      >
        {libelle}
      </Button>
      {ouvert ? (
        <div role="menu" className="absolute right-0 z-20 mt-1 flex w-40 flex-col rounded-xl border border-border bg-surface p-1 shadow-card">
          {FORMATS.map((f) => (
            <button
              key={f.format}
              role="menuitem"
              type="button"
              className="flex items-center gap-2 rounded-lg px-3 py-2 text-left text-sm font-bold text-fg-muted hover:bg-surface-muted hover:text-fg"
              onClick={() => {
                creation.mutate(f.format)
              }}
            >
              {f.icone}
              {f.libelle}
            </button>
          ))}
        </div>
      ) : null}
    </div>
  )
}
