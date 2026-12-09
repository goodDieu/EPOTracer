import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ClipboardList, Pencil, Plus, Trash2 } from 'lucide-react'
import { Alert, Badge, Button, Card, CardBody, CardHeader, EmptyState, IconButton, Input, Modal, PageHeader, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { entreprisesApi } from '../api'
import type { Grille } from '../types'

interface CritereSaisi {
  intitule: string
  bareme: string
  poids: string
}

/** Administration : grilles d'évaluation utilisées par les entreprises marraines. */
export default function GrillesPage() {
  const grilles = useQuery({ queryKey: ['grilles'], queryFn: () => entreprisesApi.grilles() })
  const [edition, setEdition] = useState<Grille | 'nouvelle' | null>(null)
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Administration"
        title="Grilles d'évaluation"
        description="Critères notés par les entreprises marraines après la soutenance. Les poids totalisent 100 % ; une grille utilisée n'est plus modifiable."
        icon={<ClipboardList aria-hidden className="size-5" />}
        actions={
          <Button
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setEdition('nouvelle')
            }}
          >
            Nouvelle grille
          </Button>
        }
      />
      {grilles.isPending ? (
        <ChargementPage label="Chargement…" />
      ) : grilles.isError ? (
        <ErreurRequete erreur={grilles.error} onRessayer={() => void grilles.refetch()} />
      ) : !grilles.data.length ? (
        <Card>
          <EmptyState icon={<ClipboardList aria-hidden className="size-6" />} title="Aucune grille" />
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {grilles.data.map((g) => (
            <Card key={g.id}>
              <CardHeader title={`${g.intitule} · v${g.version}`} icon={<ClipboardList aria-hidden className="size-4 text-forest" />} />
              <CardBody>
                <div className="mb-2 flex gap-2">
                  <Badge tone={g.actif ? 'success' : 'neutral'}>{g.actif ? 'Active' : 'Inactive'}</Badge>
                  {g.utilisee ? <Badge tone="info">Déjà utilisée</Badge> : null}
                </div>
                <ul className="flex flex-col divide-y divide-border text-sm">
                  {g.criteres.map((c) => (
                    <li key={c.id} className="flex justify-between py-1.5">
                      <span>{c.intitule}</span>
                      <span className="text-fg-subtle">
                        / {c.bareme} · {c.poids} %
                      </span>
                    </li>
                  ))}
                </ul>
                {!g.utilisee ? (
                  <div className="mt-3 flex justify-end">
                    <Button
                      size="sm"
                      variant="secondary"
                      icon={<Pencil aria-hidden className="size-4" />}
                      onClick={() => {
                        setEdition(g)
                      }}
                    >
                      Modifier
                    </Button>
                  </div>
                ) : null}
              </CardBody>
            </Card>
          ))}
        </div>
      )}
      {edition ? (
        <GrilleModal
          grille={edition === 'nouvelle' ? null : edition}
          onClose={() => {
            setEdition(null)
          }}
        />
      ) : null}
    </div>
  )
}

function GrilleModal({ grille, onClose }: { grille: Grille | null; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [intitule, setIntitule] = useState(grille?.intitule ?? '')
  const [criteres, setCriteres] = useState<CritereSaisi[]>(
    grille?.criteres.map((c) => ({ intitule: c.intitule, bareme: String(c.bareme), poids: String(c.poids) })) ?? [{ intitule: '', bareme: '20', poids: '100' }],
  )
  const total = criteres.reduce((s, c) => s + Number(c.poids || 0), 0)
  const envoi = useMutation({
    mutationFn: () =>
      entreprisesApi.enregistrerGrille(grille?.id ?? null, {
        intitule: intitule.trim(),
        actif: true,
        criteres: criteres.map((c) => ({ intitule: c.intitule.trim(), bareme: Number(c.bareme), poids: Number(c.poids) })),
      }),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['grilles'] })
      onClose()
    },
  })
  const maj = (i: number, champ: keyof CritereSaisi, v: string) => {
    setCriteres((cs) => cs.map((c, k) => (k === i ? { ...c, [champ]: v } : c)))
  }
  return (
    <Modal
      open
      size="lg"
      title={grille ? `Modifier ${grille.intitule}` : 'Nouvelle grille'}
      onClose={onClose}
      footer={
        <Button
          loading={envoi.isPending}
          disabled={Math.abs(total - 100) > 0.01 || intitule.trim().length < 3}
          onClick={() => {
            envoi.mutate()
          }}
        >
          Enregistrer
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <Input
          placeholder="ex. Grille entreprise — PFA"
          id="grille-intitule"
          label="Intitulé"
          value={intitule}
          onChange={(e) => {
            setIntitule(e.target.value)
          }}
        />
        {criteres.map((c, i) => (
          <div key={i} className="grid grid-cols-[1fr_6rem_6rem_auto] items-end gap-2">
            <Input
              placeholder="ex. Qualité du prototype"
              id={`critere-${i}`}
              label={`Critère ${i + 1}`}
              value={c.intitule}
              onChange={(e) => {
                maj(i, 'intitule', e.target.value)
              }}
            />
            <Input
              placeholder="ex. 20"
              id={`bareme-${i}`}
              type="number"
              min={1}
              label="Barème"
              value={c.bareme}
              onChange={(e) => {
                maj(i, 'bareme', e.target.value)
              }}
            />
            <Input
              placeholder="ex. 40"
              id={`poids-${i}`}
              type="number"
              min={0}
              label="Poids %"
              value={c.poids}
              onChange={(e) => {
                maj(i, 'poids', e.target.value)
              }}
            />
            <IconButton
              label={`Retirer le critère ${i + 1}`}
              disabled={criteres.length <= 1}
              onClick={() => {
                setCriteres((cs) => cs.filter((_, k) => k !== i))
              }}
            >
              <Trash2 aria-hidden className="size-4" />
            </IconButton>
          </div>
        ))}
        <div className="flex items-center justify-between">
          <Button
            size="sm"
            variant="secondary"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => {
              setCriteres((cs) => [...cs, { intitule: '', bareme: '20', poids: '0' }])
            }}
          >
            Ajouter un critère
          </Button>
          <span className={Math.abs(total - 100) > 0.01 ? 'text-sm font-bold text-danger' : 'text-sm font-bold text-success'}>Total des poids : {total} %</span>
        </div>
      </div>
    </Modal>
  )
}
