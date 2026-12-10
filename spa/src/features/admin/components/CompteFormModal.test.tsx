import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { rendreComposant } from '@/test/rendu'
import { corpsJson, simulerApi } from '@/test/utils'
import { CompteFormModal } from './CompteFormModal'

function serveur() {
  return simulerApi((url, init) => {
    if (url.startsWith('/api/v1/references/departements')) return { status: 200, body: { data: [{ id: 'dep-gl', libelle: 'Génie Logiciel' }] } }
    if (url.startsWith('/api/v1/references/classes')) return { status: 200, body: { data: [{ id: 'cl-l3', libelle: 'L3 GL' }] } }
    if (url.startsWith('/api/v1/references/laboratoires')) return { status: 200, body: { data: [] } }
    if (url.endsWith('/admin/comptes') && init.method === 'POST') {
      return { status: 201, body: { message: 'Compte créé. Une invitation a été envoyée à amadou@exemple.bf.', data: {} } }
    }
    return { status: 404, body: {} }
  })
}

describe('Création de compte par l’administration', () => {
  it('adapte les champs au profil et exige l’INE d’un étudiant', async () => {
    const user = userEvent.setup()
    const appels = serveur()
    const fermer = vi.fn()
    rendreComposant(<CompteFormModal open compte={null} onClose={fermer} />)

    // Enseignant par défaut : pas d'INE.
    expect(await screen.findByLabelText('Grade (facultatif)')).toBeInTheDocument()
    expect(screen.queryByLabelText('INE')).not.toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText('Profil'), 'ETUDIANT')
    expect(screen.getByLabelText('INE')).toBeInTheDocument()

    await user.type(screen.getByLabelText('Prénom'), 'Amadou')
    await user.type(screen.getByLabelText('Nom'), 'Ouedraogo')
    await user.type(screen.getByLabelText('Adresse e-mail'), 'amadou@exemple.bf')
    await user.click(screen.getByRole('button', { name: 'Créer et inviter' }))

    expect(await screen.findByText('Choisissez le département.')).toBeInTheDocument()
    expect(screen.getByText(/Saisissez l'INE/)).toBeInTheDocument()

    await waitFor(() => {
      expect(screen.getByRole('option', { name: 'Génie Logiciel' })).toBeInTheDocument()
    })
    await user.selectOptions(screen.getByLabelText('Département'), 'dep-gl')
    await waitFor(() => {
      expect(screen.getByRole('option', { name: 'L3 GL' })).toBeInTheDocument()
    })
    await user.selectOptions(screen.getByLabelText('Classe (facultatif)'), 'cl-l3')
    await user.type(screen.getByLabelText('INE'), 'n01234520231')
    await user.click(screen.getByRole('button', { name: 'Créer et inviter' }))

    await waitFor(() => {
      expect(fermer).toHaveBeenCalled()
    })
    const creation = appels.find((a) => a.url.endsWith('/admin/comptes'))
    expect(corpsJson(creation)).toMatchObject({
      type_profil: 'ETUDIANT',
      ine: 'N01234520231',
      departement_id: 'dep-gl',
      classe_id: 'cl-l3',
      password: null,
    })
    expect(await screen.findByText(/Une invitation a été envoyée/)).toBeInTheDocument()
  })

  it('le mot de passe provisoire a un bouton afficher/masquer et n’est jamais obligatoire', async () => {
    serveur()
    rendreComposant(<CompteFormModal open compte={null} onClose={vi.fn()} />)

    const champ = await screen.findByLabelText('Mot de passe provisoire (facultatif)')
    expect(champ).toHaveAttribute('type', 'password')
    await userEvent.setup().click(screen.getByRole('button', { name: 'Afficher le mot de passe' }))
    expect(champ).toHaveAttribute('type', 'text')
  })
})
