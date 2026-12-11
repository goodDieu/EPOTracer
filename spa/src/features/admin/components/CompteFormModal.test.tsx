import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { rendreComposant } from '@/test/rendu'
import { corpsJson, simulerApi } from '@/test/utils'
import { CompteFormModal } from './CompteFormModal'

function serveur() {
  return simulerApi((url, init) => {
    if (url.startsWith('/api/v1/references/departements')) return { status: 200, body: { data: [{ id: 'dep-gl', libelle: 'Génie Logiciel' }] } }
    if (url.startsWith('/api/v1/references/filieres')) return { status: 200, body: { data: [{ id: 'fil-dev', libelle: 'Développement' }] } }
    if (url.startsWith('/api/v1/references/classes?filiere_id=fil-dev')) return { status: 200, body: { data: [{ id: 'cl-l3', libelle: 'L3 GL' }] } }
    if (url.startsWith('/api/v1/references/laboratoires')) return { status: 200, body: { data: [] } }
    if (url.endsWith('/admin/comptes') && init.method === 'POST') {
      return { status: 201, body: { message: 'Compte créé. Une invitation a été envoyée à amadou@exemple.bf.', data: {} } }
    }
    return { status: 404, body: {} }
  })
}

describe('Création de compte par l’administration', () => {
  it('adapte les champs au profil, exige l’INE d’un étudiant et propose Département → Filière → Classe', async () => {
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

    // Étudiant : rattachement facultatif, seul l'INE manque.
    expect(await screen.findByText(/Saisissez l'INE/)).toBeInTheDocument()
    expect(screen.queryByText('Choisissez le département.')).not.toBeInTheDocument()
    expect(screen.getByLabelText('Filière (facultatif)')).toBeDisabled()
    expect(screen.getByLabelText('Classe (facultatif)')).toBeDisabled()

    await waitFor(() => {
      expect(screen.getByRole('option', { name: 'Génie Logiciel' })).toBeInTheDocument()
    })
    await user.selectOptions(screen.getByLabelText('Département (facultatif)'), 'dep-gl')
    await waitFor(() => {
      expect(screen.getByRole('option', { name: 'Développement' })).toBeInTheDocument()
    })
    await user.selectOptions(screen.getByLabelText('Filière (facultatif)'), 'fil-dev')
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
      filiere_id: 'fil-dev',
      classe_id: 'cl-l3',
      password: null,
    })
    expect(await screen.findByText(/Une invitation a été envoyée/)).toBeInTheDocument()
  })

  it('un enseignant doit avoir un département', async () => {
    const user = userEvent.setup()
    serveur()
    rendreComposant(<CompteFormModal open compte={null} onClose={vi.fn()} />)
    await user.type(await screen.findByLabelText('Prénom'), 'Awa')
    await user.type(screen.getByLabelText('Nom'), 'Traoré')
    await user.type(screen.getByLabelText('Adresse e-mail'), 'awa@exemple.bf')
    await user.click(screen.getByRole('button', { name: 'Créer et inviter' }))
    expect(await screen.findByText('Choisissez le département.')).toBeInTheDocument()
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
