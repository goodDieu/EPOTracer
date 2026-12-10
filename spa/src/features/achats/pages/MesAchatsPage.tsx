import { useQuery } from '@tanstack/react-query'
import { Boxes, ShoppingCart } from 'lucide-react'
import { Card, EmptyState, PageHeader, Spinner } from '@/components/ui'
import { MaterielProjet } from '@/features/laboratoire/components/MaterielProjet'
import { projetApi } from '@/features/suivi/api'
import { projetsApi } from '@/features/sujets/api'
import { AchatsProjet } from '../components/AchatsProjet'

/** Projet en cours de l'étudiant (le plus récent non clôturé). */
function useProjetCourant() {
  const projets = useQuery({ queryKey: ['projets', 'courant'], queryFn: () => projetsApi.lister({ par_page: 20 }) })
  const courant = (projets.data?.data ?? []).find((p) => p.statut.code !== 'CLOTURE')
  const detail = useQuery({ queryKey: ['projet', courant?.id], queryFn: () => projetApi.lire(courant?.id ?? ''), enabled: courant !== undefined })
  return { chargement: projets.isPending || (courant !== undefined && detail.isPending), projet: detail.data }
}

function SansProjet({ icone }: { icone: React.ReactNode }) {
  return (
    <Card>
      <EmptyState icon={icone} title="Aucun projet en cours" description="Les achats et le matériel s'ouvrent dès que votre équipe a un sujet attribué." />
    </Card>
  )
}

export function MesAchatsPage() {
  const { chargement, projet } = useProjetCourant()
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace étudiant"
        title="Listes d'achat"
        description={
          projet ? `${projet.titre} : le chef d'équipe rédige la liste ; le CSAF la valide dans la limite du budget, puis le laboratoire achète.` : "Le matériel à acheter pour le projet de l'équipe."
        }
        icon={<ShoppingCart aria-hidden className="size-5" />}
      />
      {chargement ? <Spinner label="Chargement…" /> : projet ? <AchatsProjet projet={projet} /> : <SansProjet icone={<ShoppingCart aria-hidden className="size-6" />} />}
    </div>
  )
}

export function MonMaterielPage() {
  const { chargement, projet } = useProjetCourant()
  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow="Espace étudiant"
        title="Matériel"
        description="Explorez le stock du laboratoire, réservez, puis récupérez le matériel avec le bon de remise."
        icon={<Boxes aria-hidden className="size-5" />}
      />
      {chargement ? <Spinner label="Chargement…" /> : projet ? <MaterielProjet projet={projet} /> : <SansProjet icone={<Boxes aria-hidden className="size-6" />} />}
    </div>
  )
}
