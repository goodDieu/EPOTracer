import { describe, expect, it } from 'vitest'
import type { TypeProfil } from '@/features/auth/types'
import { utilisateurDemo } from '@/test/utils'
import { construireFil } from './filAriane'

const profil = (code: TypeProfil, chef = false) =>
  utilisateurDemo({ type_profil: { code, libelle: code }, chef_departement: chef ? { departement_id: 'gi', departement: 'Génie Informatique' } : null })

describe("Fil d'Ariane : carte des routes", () => {
  it('rien sur le tableau de bord ni sur une adresse inconnue', () => {
    expect(construireFil('/', profil('ETUDIANT'))).toEqual([])
    expect(construireFil('/introuvable', profil('ETUDIANT'))).toEqual([])
  })

  it('une page du menu : Accueil puis la page, sans lien sur la page courante', () => {
    expect(construireFil('/equipes', profil('ETUDIANT'))).toEqual([{ libelle: 'Accueil', to: '/' }, { libelle: 'Mes équipes' }])
    expect(construireFil('/profil', profil('CSAF'))).toEqual([{ libelle: 'Accueil', to: '/' }, { libelle: 'Mon profil' }])
  })

  it('le parent dépend du profil et la page porte son nom réel', () => {
    const noms = { '/sujets/s1': 'Serre connectée' }
    expect(construireFil('/sujets/s1', profil('ENSEIGNANT'), noms)).toEqual([
      { libelle: 'Accueil', to: '/' },
      { libelle: 'Mes sujets', to: '/mes-sujets' },
      { libelle: 'Serre connectée' },
    ])
    expect(construireFil('/sujets/s1/modifier', profil('ETUDIANT'), noms).map((m) => m.libelle)).toEqual(['Accueil', 'Mes idées', 'Serre connectée', 'Modifier'])
    expect(construireFil('/projets/p1', profil('ENTREPRISE'), { '/projets/p1': 'Banc solaire' }).map((m) => m.to)).toEqual(['/', '/projets-suivis', undefined])
  })

  it('nom pas encore chargé : points de suspension', () => {
    expect(construireFil('/projets-anterieurs/archives/a1', profil('ETUDIANT')).map((m) => m.libelle)).toEqual(['Accueil', 'Projets antérieurs', '…'])
  })

  it('projets antérieurs : gestion puis nouvelle fiche', () => {
    expect(construireFil('/projets-anterieurs/archives/nouveau', profil('ENSEIGNANT', true)).map((m) => m.libelle)).toEqual([
      'Accueil',
      'Projets antérieurs',
      'Gérer les projets antérieurs',
      'Nouveau projet antérieur',
    ])
  })
})
