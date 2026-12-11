import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { rendreComposant } from '@/test/rendu'
import { simulerApi } from '@/test/utils'
import { ImportListeModal } from './ImportListeModal'

const analyse = {
  id: 'import-1',
  nom_fichier: 'liste.xlsx',
  format: 'xlsx',
  resume: {
    total: 4,
    nouveaux: 2,
    deja_presents: 1,
    doublons: 0,
    conflits: 0,
    invalides: 1,
    instituts_a_creer: [],
    departements_a_creer: ['Génie Logiciel'],
    filieres_a_creer: [{ departement: 'Génie Logiciel', filiere: 'Développement' }],
    classes_a_creer: [{ departement: 'Génie Logiciel', filiere: 'Développement', classe: 'L3 GL' }],
  },
  lignes: [
    { ligne: 2, institut: 'ISI', departement: 'Génie Logiciel', filiere: 'Développement', classe: 'L3 GL', ine: 'N01234520231', email: 'a@exemple.bf', statut: 'NOUVEAU', message: null },
    { ligne: 3, institut: 'ISI', departement: 'Génie Logiciel', filiere: 'Développement', classe: 'L3 GL', ine: 'N06789020232', email: 'b@exemple.bf', statut: 'NOUVEAU', message: null },
    { ligne: 4, institut: 'ISI', departement: 'Génie Logiciel', filiere: 'Développement', classe: 'L3 GL', ine: 'N05555555555', email: 'c@exemple.bf', statut: 'DEJA_PRESENT', message: 'Déjà dans la liste officielle.' },
    { ligne: 5, institut: 'ISI', departement: 'Génie Logiciel', filiere: 'Développement', classe: 'L3 GL', ine: '??', email: 'x@exemple.bf', statut: 'INVALIDE', message: 'INE invalide' },
  ],
}

describe('Import de la liste officielle', () => {
  it("analyse le fichier, montre l'aperçu puis confirme l'import", async () => {
    const user = userEvent.setup()
    const fermer = vi.fn()
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/admin/etudiants-autorises/imports') && init.method === 'POST') return { status: 201, body: { data: analyse } }
      if (url.endsWith('/imports/import-1/confirmer')) return { status: 200, body: { message: '2 étudiant(s) ajouté(s) à la liste officielle.', data: {} } }
      return { status: 404, body: {} }
    })

    rendreComposant(<ImportListeModal open onClose={fermer} />)

    const bouton = await screen.findByRole('button', { name: 'Analyser le fichier' })
    expect(bouton).toBeDisabled()

    const fichier = new File(['contenu'], 'liste.xlsx', { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    await user.upload(screen.getByLabelText(/Glissez le fichier ici/), fichier)
    expect(screen.getByText('liste.xlsx')).toBeInTheDocument()
    await user.click(bouton)

    // Aperçu : compteurs, créations automatiques, lignes à vérifier seulement.
    expect(await screen.findByRole('heading', { name: 'Vérifier avant d’importer' })).toBeInTheDocument()
    expect(screen.getByText('Seront créés automatiquement')).toBeInTheDocument()
    expect(screen.getByText(/Département\(s\) : Génie Logiciel/)).toBeInTheDocument()
    expect(screen.getByText(/Filière\(s\) : Développement \(Génie Logiciel\)/)).toBeInTheDocument()
    expect(screen.getByText(/Classe\(s\) : L3 GL \(Développement, Génie Logiciel\)/)).toBeInTheDocument()
    const tableau = screen.getByRole('table', { name: 'Aperçu des lignes du fichier' })
    expect(within(tableau).getByText('INE invalide')).toBeInTheDocument()
    expect(within(tableau).queryByText('a@exemple.bf')).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Toutes les lignes' }))
    expect(within(screen.getByRole('table')).getByText('a@exemple.bf')).toBeInTheDocument()

    const envoi = appels.find((a) => a.url.endsWith('/imports'))
    expect(envoi?.init.body).toBeInstanceOf(FormData)

    await user.click(screen.getByRole('button', { name: 'Importer 2 étudiants' }))
    await waitFor(() => {
      expect(fermer).toHaveBeenCalled()
    })
    expect(await screen.findByText('2 étudiant(s) ajouté(s) à la liste officielle.')).toBeInTheDocument()
  })

  it("affiche clairement l'erreur d'un fichier refusé", async () => {
    // Le sélecteur du navigateur permet aussi de choisir « Tous les fichiers ».
    const user = userEvent.setup({ applyAccept: false })
    simulerApi(() => ({ status: 422, body: { message: 'Format non reconnu. Utilisez un fichier .json, .csv ou .xlsx (modèles téléchargeables).', code: 'FICHIER_INVALIDE' } }))
    rendreComposant(<ImportListeModal open onClose={vi.fn()} />)

    await user.upload(await screen.findByLabelText(/Glissez le fichier ici/), new File(['x'], 'liste.pdf', { type: 'application/pdf' }))
    await user.click(screen.getByRole('button', { name: 'Analyser le fichier' }))

    expect(await screen.findByText(/Format non reconnu/)).toBeInTheDocument()
  })
})
