import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { corpsJson, rendreApplication, simulerApi } from '@/test/utils'

async function remplir(user: ReturnType<typeof userEvent.setup>, motDePasse = 'Etudiant-EPO-2026!') {
  await user.type(await screen.findByLabelText('INE'), 'n01234520231')
  await user.type(screen.getByLabelText('Prénom'), 'Amadou')
  await user.type(screen.getByLabelText('Nom'), 'Ouedraogo')
  await user.type(screen.getByLabelText('Adresse e-mail'), 'amadou@exemple.bf')
  await user.type(screen.getByLabelText('Mot de passe'), motDePasse)
  await user.type(screen.getByLabelText('Confirmation du mot de passe'), motDePasse)
}

describe("Inscription d'un étudiant", () => {
  it('vérifie la robustesse du mot de passe avant tout envoi', async () => {
    const user = userEvent.setup()
    const appels = simulerApi(() => ({ status: 401, body: {} }))
    rendreApplication('/inscription')

    await remplir(user, 'faible')
    await user.click(screen.getByRole('button', { name: 'Créer mon compte' }))

    expect(await screen.findByText('Le mot de passe doit contenir au moins 12 caractères.')).toBeInTheDocument()
    expect(appels.some((a) => a.url.endsWith('/auth/register'))).toBe(false)
  })

  it("envoie l'inscription et invite à confirmer l'adresse", async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url) =>
      url.endsWith('/auth/register') ? { status: 201, body: { message: 'Compte créé.' } } : { status: 401, body: {} },
    )
    rendreApplication('/inscription')

    await remplir(user)
    await user.click(screen.getByRole('button', { name: 'Créer mon compte' }))

    expect(await screen.findByRole('heading', { name: 'Vérifiez votre boîte e-mail' })).toBeInTheDocument()
    expect(screen.getByText(/amadou@exemple.bf/)).toBeInTheDocument()
    const envoi = appels.find((a) => a.url.endsWith('/auth/register'))
    expect(corpsJson(envoi)).toMatchObject({ ine: 'N01234520231', telephone: null })
  })

  it("reporte sous le champ l'erreur renvoyée par l'API", async () => {
    const user = userEvent.setup()
    simulerApi((url) =>
      url.endsWith('/auth/register')
        ? { status: 422, body: { message: 'Données invalides', code: 'VALIDATION', errors: { ine: ['Un compte existe déjà avec cet INE.'] } } }
        : { status: 401, body: {} },
    )
    rendreApplication('/inscription')

    await remplir(user)
    await user.click(screen.getByRole('button', { name: 'Créer mon compte' }))

    expect(await screen.findByText('Un compte existe déjà avec cet INE.')).toBeInTheDocument()
  })

  it("la page de connexion propose l'inscription étudiant et entreprise", async () => {
    simulerApi(() => ({ status: 401, body: {} }))
    rendreApplication('/connexion')

    expect(await screen.findByRole('link', { name: 'Je suis étudiant' })).toHaveAttribute('href', '/inscription')
    expect(screen.getByRole('link', { name: 'Je représente une entreprise' })).toHaveAttribute('href', '/inscription-entreprise')
  })

  it("affiche l'état du compte après confirmation de l'adresse", async () => {
    simulerApi(() => ({ status: 401, body: {} }))
    rendreApplication('/email-confirme?etat=actif')
    expect(await screen.findByRole('heading', { name: 'Compte activé' })).toBeInTheDocument()
  })
})
