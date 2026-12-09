import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FilePlus2, ShoppingCart } from 'lucide-react'
import { Alert, Button, EmptyState, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { achatsApi } from '../api'
import { BudgetCarte } from './BudgetCarte'
import { ListeAchatEditeur } from './ListeAchatEditeur'

const REDACTION = ['EXPLORATION_STOCK', 'REDACTION_ACHATS', 'LISTE_REJETEE']
const COMPLEMENT = ['APPROVISIONNEMENT', 'MATERIEL_PRET', 'REALISATION']

/** Achats d'un projet : budget de l'équipe et listes (principale puis complémentaires). */
export function AchatsProjet({ projet }: { projet: { id: string; statut: { code: string }; aucun_achat_necessaire?: boolean; permissions: { piloter: boolean } } }) {
  const toast = useToast()
  const client = useQueryClient()
  const listes = useQuery({ queryKey: ['listes-achat', 'projet', projet.id], queryFn: () => achatsApi.listesProjet(projet.id) })
  const creation = useMutation({
    mutationFn: (type: 'PRINCIPALE' | 'COMPLEMENTAIRE') => achatsApi.creer(projet.id, type),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['listes-achat'] })
      void client.invalidateQueries({ queryKey: ['projet'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })
  const toutes = listes.data ?? []
  const enCours = toutes.some((l) => ['BROUILLON', 'SOUMISE'].includes(l.statut.code))
  const principaleValidee = toutes.some((l) => l.type.code === 'PRINCIPALE' && ['VALIDEE', 'AJUSTEE'].includes(l.statut.code))
  const peutPrincipale = projet.permissions.piloter && REDACTION.includes(projet.statut.code) && !enCours && !principaleValidee
  const peutComplement = projet.permissions.piloter && COMPLEMENT.includes(projet.statut.code) && principaleValidee && !enCours

  return (
    <div className="flex flex-col gap-5">
      <BudgetCarte projetId={projet.id} />
      {projet.statut.code === 'AFFECTE' ? <Alert tone="info">Explorez d'abord le stock du laboratoire (onglet Matériel) : ce qui y est disponible n'a pas besoin d'être acheté.</Alert> : null}
      {peutPrincipale || peutComplement ? (
        <div className="flex justify-end">
          <Button
            loading={creation.isPending}
            icon={<FilePlus2 aria-hidden className="size-4" />}
            onClick={() => {
              creation.mutate(peutPrincipale ? 'PRINCIPALE' : 'COMPLEMENTAIRE')
            }}
          >
            {peutPrincipale ? 'Rédiger la liste d’achat' : 'Rédiger une liste complémentaire'}
          </Button>
        </div>
      ) : null}
      {listes.isPending ? (
        <ChargementPage compact label="Chargement des listes…" />
      ) : listes.isError ? (
        <ErreurRequete compact erreur={listes.error} onRessayer={() => void listes.refetch()} />
      ) : toutes.length === 0 ? (
        <EmptyState
          icon={<ShoppingCart aria-hidden className="size-6" />}
          title={projet.aucun_achat_necessaire ? 'Aucun achat nécessaire' : 'Aucune liste d’achat'}
          description={projet.aucun_achat_necessaire ? 'L’équipe a déclaré que le stock réservé suffisait.' : 'Le chef d’équipe rédige la liste une fois l’exploration du stock terminée.'}
        />
      ) : (
        toutes.map((l) => <ListeAchatEditeur key={l.id} liste={l} />)
      )}
    </div>
  )
}
