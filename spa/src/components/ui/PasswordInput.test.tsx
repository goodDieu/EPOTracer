import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { PasswordInput } from './PasswordInput'

describe('PasswordInput', () => {
  it('masque la saisie par défaut puis l’affiche et la masque au clic', async () => {
    const user = userEvent.setup()
    render(<PasswordInput id="mdp" label="Mot de passe" />)

    const champ = screen.getByLabelText('Mot de passe')
    expect(champ).toHaveAttribute('type', 'password')

    const bouton = screen.getByRole('button', { name: 'Afficher le mot de passe' })
    expect(bouton).toHaveAttribute('aria-pressed', 'false')

    await user.click(bouton)
    expect(champ).toHaveAttribute('type', 'text')
    expect(screen.getByRole('button', { name: 'Masquer le mot de passe' })).toHaveAttribute('aria-pressed', 'true')

    await user.click(screen.getByRole('button', { name: 'Masquer le mot de passe' }))
    expect(champ).toHaveAttribute('type', 'password')
  })

  it('le bouton est utilisable au clavier et ne soumet pas le formulaire', async () => {
    const user = userEvent.setup()
    let soumis = false
    render(
      <form
        onSubmit={(e) => {
          e.preventDefault()
          soumis = true
        }}
      >
        <PasswordInput id="mdp" label="Mot de passe" />
      </form>,
    )

    await user.tab()
    await user.tab()
    expect(screen.getByRole('button', { name: 'Afficher le mot de passe' })).toHaveFocus()
    await user.keyboard('{Enter}')
    expect(screen.getByLabelText('Mot de passe')).toHaveAttribute('type', 'text')
    expect(soumis).toBe(false)
  })

  it('relie le message d’erreur au champ', () => {
    render(<PasswordInput id="mdp" label="Mot de passe" error="Saisissez votre mot de passe." />)

    const champ = screen.getByLabelText('Mot de passe')
    expect(champ).toHaveAttribute('aria-invalid', 'true')
    expect(champ).toHaveAccessibleDescription('Saisissez votre mot de passe.')
  })
})
