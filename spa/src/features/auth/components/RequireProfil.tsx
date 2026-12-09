import { Outlet } from 'react-router'
import { PageErreur } from '@/components/layout/PageErreur'
import { useUtilisateur } from '../hooks'
import type { TypeProfil } from '../types'

/** Écrans réservés : un autre profil voit la page « Accès réservé » (l'API refuse de toute façon). */
export function RequireProfil({ profils, chef = false }: { profils: TypeProfil[]; chef?: boolean }) {
  const utilisateur = useUtilisateur()
  const autorise = profils.includes(utilisateur.type_profil.code) || (chef && utilisateur.chef_departement !== null)

  return autorise ? <Outlet /> : <PageErreur type="interdit" />
}
