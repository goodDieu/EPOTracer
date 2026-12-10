import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { History, PiggyBank } from 'lucide-react'
import { Link } from 'react-router'
import { Alert, Badge, Button, DataTable, Input, Modal, Textarea, useToast, type Colonne } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure, formatFcfa, NON_RENSEIGNE } from '@/lib/format'
import { achatsApi } from '../api'
import type { LigneBudget } from '../types'

/** Budgets, engagements et dépenses réelles des équipes ; le CSAF peut fixer le budget. */
export function TableauBudgets({ lignes, chargement, gerer }: { lignes: LigneBudget[] | undefined; chargement: boolean; gerer: boolean }) {
  const [cible, setCible] = useState<{ ligne: LigneBudget; mode: 'budget' | 'historique' } | null>(null)
  const colonnes: Colonne<LigneBudget>[] = [
    {
      cle: 'equipe',
      titre: 'Équipe',
      rendu: (l) => (
        <span className="flex flex-col">
          <strong className="text-fg">{l.equipe.nom}</strong>
          <span className="text-xs text-fg-subtle">
            {l.equipe.departement} · {l.equipe.type_projet}
          </span>
        </span>
      ),
    },
    {
      cle: 'projet',
      titre: 'Projet',
      rendu: (l) =>
        l.projet ? (
          <Link className="hover:text-forest hover:underline" to={`/projets/${l.projet.id}?onglet=achats`}>
            {l.projet.titre}
          </Link>
        ) : (
          NON_RENSEIGNE
        ),
    },
    { cle: 'budget', titre: 'Budget', className: 'text-right', rendu: (l) => formatFcfa(l.budget) },
    { cle: 'engage', titre: 'Engagé', className: 'text-right', rendu: (l) => formatFcfa(l.engage) },
    { cle: 'reel', titre: 'Dépense réelle', className: 'text-right', rendu: (l) => formatFcfa(l.depense_ecole) },
    {
      cle: 'restant',
      titre: 'Restant',
      className: 'text-right',
      rendu: (l) => (l.depassement ? <Badge tone="danger">Dépassement</Badge> : l.budget === null ? <Badge tone="warning">À fixer</Badge> : formatFcfa(l.restant)),
    },
    ...(gerer
      ? [
          {
            cle: 'actions',
            titre: 'Actions',
            className: 'text-right',
            rendu: (l: LigneBudget) => (
              <span className="inline-flex gap-1">
                <Button
                  size="sm"
                  variant="secondary"
                  icon={<PiggyBank aria-hidden className="size-4" />}
                  onClick={() => {
                    setCible({ ligne: l, mode: 'budget' })
                  }}
                >
                  {l.budget === null ? 'Fixer' : 'Modifier'}
                </Button>
                <Button
                  size="sm"
                  variant="ghost"
                  aria-label={`Historique du budget de ${l.equipe.nom}`}
                  icon={<History aria-hidden className="size-4" />}
                  onClick={() => {
                    setCible({ ligne: l, mode: 'historique' })
                  }}
                />
              </span>
            ),
          },
        ]
      : []),
  ]
  return (
    <>
      <DataTable
        legende="Budgets des équipes"
        colonnes={colonnes}
        lignes={lignes}
        cleLigne={(l) => l.equipe.id}
        chargement={chargement}
        vide={{ titre: 'Aucune équipe avec projet', icone: <PiggyBank aria-hidden className="size-7" /> }}
      />
      {cible?.mode === 'budget' ? (
        <BudgetModal
          ligne={cible.ligne}
          onClose={() => {
            setCible(null)
          }}
        />
      ) : null}
      {cible?.mode === 'historique' ? (
        <HistoriqueModal
          ligne={cible.ligne}
          onClose={() => {
            setCible(null)
          }}
        />
      ) : null}
    </>
  )
}

function BudgetModal({ ligne, onClose }: { ligne: LigneBudget; onClose: () => void }) {
  const toast = useToast()
  const client = useQueryClient()
  const [montant, setMontant] = useState(ligne.budget === null ? '' : String(ligne.budget))
  const [motif, setMotif] = useState('')
  const [tente, setTente] = useState(false)
  const envoi = useMutation({
    mutationFn: () => achatsApi.definirBudget(ligne.equipe.id, Number(montant), motif.trim()),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['budgets'] })
      onClose()
    },
  })
  const invalide = montant === '' || Number(montant) < 0 || motif.trim().length < 3
  return (
    <Modal
      open
      title={`Budget de l'équipe ${ligne.equipe.nom}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button
            loading={envoi.isPending}
            icon={<PiggyBank aria-hidden className="size-4" />}
            onClick={() => {
              setTente(true)
              if (!invalide) envoi.mutate()
            }}
          >
            Enregistrer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {envoi.isError ? <Alert tone="danger">{messageErreur(envoi.error)}</Alert> : null}
        <p className="text-sm text-fg-muted">Déjà engagé sur des listes validées : {formatFcfa(ligne.engage)}. Le budget ne peut pas descendre en dessous.</p>
        <Input
          placeholder="ex. 75000"
          id="budget-montant"
          type="number"
          min={0}
          label="Montant alloué (FCFA)"
          value={montant}
          onChange={(e) => {
            setMontant(e.target.value)
          }}
          error={tente && montant === '' ? 'Indiquez le montant.' : undefined}
        />
        <Textarea
          placeholder="ex. Dotation PFA de l'année"
          id="budget-motif"
          label="Motif"
          value={motif}
          onChange={(e) => {
            setMotif(e.target.value)
          }}
          error={tente && motif.trim().length < 3 ? 'Le motif est conservé dans l’historique.' : undefined}
        />
      </div>
    </Modal>
  )
}

function HistoriqueModal({ ligne, onClose }: { ligne: LigneBudget; onClose: () => void }) {
  const historique = useQuery({ queryKey: ['budgets', 'historique', ligne.equipe.id], queryFn: () => achatsApi.historiqueBudget(ligne.equipe.id) })
  return (
    <Modal open title={`Historique du budget de ${ligne.equipe.nom}`} onClose={onClose}>
      {historique.data?.length ? (
        <ol className="flex flex-col gap-3">
          {historique.data.map((h, i) => (
            <li key={i} className="rounded-lg border border-border px-3 py-2 text-sm">
              <p className="font-bold text-fg">
                {h.ancien === null ? 'Budget initial' : `${formatFcfa(h.ancien)} →`} {formatFcfa(h.nouveau)}
              </p>
              <p className="text-fg-muted">{h.motif}</p>
              <p className="text-xs text-fg-subtle">
                {h.agent ?? 'Agent inconnu'} · {formatDateHeure(h.date)}
              </p>
            </li>
          ))}
        </ol>
      ) : (
        <p className="text-sm text-fg-muted">Aucune modification enregistrée.</p>
      )}
    </Modal>
  )
}
