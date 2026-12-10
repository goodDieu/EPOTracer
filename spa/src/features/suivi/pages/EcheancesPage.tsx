import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarCheck2, CalendarRange, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Card, CardBody, CardHeader, ConfirmDialog, DataTable, Input, PageHeader, Select, useToast, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDate } from '@/lib/format'
import { echeancesApi } from '../api'
import { NATURES_ECHEANCE } from '../libelles'
import type { Echeance } from '../types'

/** Échéances du département pour l'année ouverte, fixées par le chef par nature et type de projet. */
export default function EcheancesPage() {
  const toast = useToast()
  const client = useQueryClient()
  const echeances = useQuery({
    queryKey: ['echeances'],
    queryFn: () => echeancesApi.lister(),
  })
  const [nature, setNature] = useState('')
  const [type, setType] = useState('PFA')
  const [date, setDate] = useState('')
  const [tente, setTente] = useState(false)
  const [suppression, setSuppression] = useState<Echeance | null>(null)
  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['echeances'] })
    void client.invalidateQueries({ queryKey: ['tableau-de-bord'] })
  }
  const fixation = useMutation({
    mutationFn: () => echeancesApi.fixer({ nature, type_projet: type, date_limite: date }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      rafraichir()
      setNature('')
      setDate('')
      setTente(false)
    },
  })
  const retrait = useMutation({
    mutationFn: (e: Echeance) => echeancesApi.supprimer(e.id),
    onSuccess: () => {
      toast.show('Échéance retirée.', 'success')
      rafraichir()
      setSuppression(null)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  const colonnes: Colonne<Echeance>[] = [
    {
      cle: 'nature',
      titre: 'Échéance',
      rendu: (e) => <span className="font-bold text-fg">{e.nature.libelle}</span>,
    },
    {
      cle: 'type',
      titre: 'Type',
      rendu: (e) => <Badge tone="primary">{e.type_projet}</Badge>,
    },
    {
      cle: 'date',
      titre: 'Date limite',
      rendu: (e) => formatDate(e.date_limite),
    },
    {
      cle: 'etat',
      titre: 'État',
      rendu: (e) => (e.depassee ? <Badge tone="danger">Dépassée</Badge> : <Badge tone="success">À venir</Badge>),
    },
    {
      cle: 'actions',
      titre: 'Actions',
      className: 'text-right',
      rendu: (e) => (
        <Button
          size="sm"
          variant="ghost"
          aria-label={`Retirer l'échéance ${e.nature.libelle} (${e.type_projet})`}
          icon={<Trash2 aria-hidden className="size-4" />}
          onClick={() => {
            setSuppression(e)
          }}
        />
      ),
    },
  ]

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Département"
        title="Échéances"
        description="Une fois une date limite dépassée, l'action correspondante est bloquée pour les équipes (choix du sujet, dépôt de la liste d'achat…)."
        icon={<CalendarRange aria-hidden className="size-5" />}
      />
      <Card>
        <CardHeader
          title="Fixer une échéance"
          description="Une seule date par nature et par type de projet : la saisir à nouveau la remplace."
          icon={<CalendarCheck2 aria-hidden className="size-4 text-forest" />}
        />
        <CardBody>
          <form
            noValidate
            className="grid grid-cols-1 items-end gap-4 md:grid-cols-[2fr_1fr_1fr_auto]"
            onSubmit={(e) => {
              e.preventDefault()
              setTente(true)
              if (nature && date) fixation.mutate()
            }}
          >
            <Select
              id="echeance-nature"
              label="Nature"
              placeholder="Choisir"
              options={NATURES_ECHEANCE}
              value={nature}
              onChange={(e) => {
                setNature(e.target.value)
              }}
              error={tente && !nature ? 'Choisissez la nature.' : undefined}
            />
            <Select
              id="echeance-type"
              label="Type de projet"
              options={[
                { value: 'PFA', label: 'PFA' },
                { value: 'PFE', label: 'PFE' },
              ]}
              value={type}
              onChange={(e) => {
                setType(e.target.value)
              }}
            />
            <Input
              id="echeance-date"
              type="date"
              label="Date limite"
              value={date}
              onChange={(e) => {
                setDate(e.target.value)
              }}
              error={tente && !date ? 'Choisissez la date.' : undefined}
            />
            <Button type="submit" loading={fixation.isPending} icon={<CalendarCheck2 aria-hidden className="size-4" />}>
              Enregistrer
            </Button>
          </form>
          {fixation.isError ? (
            <div className="mt-3">
              <Alert tone="danger">{messageErreur(fixation.error)}</Alert>
            </div>
          ) : null}
        </CardBody>
      </Card>
      <Card>
        <DataTable
          legende="Échéances du département"
          colonnes={colonnes}
          lignes={echeances.data}
          cleLigne={(e) => e.id}
          chargement={echeances.isPending}
          vide={{
            titre: 'Aucune échéance fixée',
            description: 'Les équipes ne sont soumises à aucune date limite tant qu’aucune échéance n’est fixée.',
            icone: <CalendarRange aria-hidden className="size-7" />,
          }}
        />
      </Card>
      <ConfirmDialog
        open={suppression !== null}
        title="Retirer l'échéance"
        confirmLabel="Retirer"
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
          L'échéance « {suppression?.nature.libelle} » ({suppression?.type_projet}) ne s'appliquera plus.
        </p>
      </ConfirmDialog>
    </div>
  )
}
