import { ShieldX } from 'lucide-react'
import { Outlet } from 'react-router'
import { Card, EmptyState } from '@/components/ui'
import { useUtilisateur } from '../hooks'
import type { TypeProfil } from '../types'

/** Écrans réservés : un autre profil voit un message clair (l'API refuse de toute façon). */
export function RequireProfil({ profils, chef = false }: { profils: TypeProfil[]; chef?: boolean }) {
  const utilisateur = useUtilisateur()
  const autorise = profils.includes(utilisateur.type_profil.code) || (chef && utilisateur.chef_departement !== null)

  if (!autorise) {
    return (
      <Card>
        <EmptyState icon={<ShieldX aria-hidden className="size-7" />} title="Accès réservé" description="Cette page n'est pas disponible pour votre profil." />
      </Card>
    )
  }

  return <Outlet />
}
