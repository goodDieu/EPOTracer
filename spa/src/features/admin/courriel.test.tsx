import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { corpsJson, rendreApplication, simulerApi, utilisateurDemo } from '@/test/utils'

const admin = utilisateurDemo({ type_profil: { code: 'ADMINISTRATEUR', libelle: 'Administrateur' } })

describe('Test d’envoi d’e-mail', () => {
  it('affiche la configuration sans secret et envoie un e-mail de test', async () => {
    const user = userEvent.setup()
    const appels = simulerApi((url, init) => {
      if (url.endsWith('/me')) return { status: 200, body: { data: admin } }
      if (url.endsWith('/admin/courriel')) {
        return {
          status: 200,
          body: {
            data: { service: 'smtp', hote: 'smtp-relay.brevo.com', port: 587, chiffrement: 'STARTTLS obligatoire', identifiant_renseigne: true, cle_renseignee: true, expediteur: 'expediteur@exemple.bf', nom_expediteur: 'EPOTracer', reponse: null, envoi_reel: true, file: { en_attente: 2, echecs: 1, derniere_erreur: 'Unauthorized', dernier_echec: null, dernier_passage: null, actif: false } },
          },
        }
      }
      if (url.endsWith('/admin/courriel/test') && init.method === 'POST') {
        return { status: 200, body: { data: { envoye: false, message: 'Connection refused', conseil: 'Serveur injoignable : vérifiez MAIL_HOST.' } } }
      }
      if (url.endsWith('/etablissement')) return { status: 200, body: { data: { nom: 'EPO', sigle: 'EPO', pays: 'Burkina Faso', logo_url: null, annee_ouverte: '2026-2027' } } }
      return { status: 200, body: { data: [] } }
    })
    rendreApplication('/etablissement')
    expect(await screen.findByText('SMTP · smtp-relay.brevo.com:587')).toBeInTheDocument()
    expect(screen.getByText('STARTTLS obligatoire')).toBeInTheDocument()
    expect(screen.getByText('2 en attente · 1 en échec')).toBeInTheDocument()
    expect(screen.getByText(/ne s'est pas manifesté depuis plus de 5 minutes/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Relancer les envois en échec' })).toBeInTheDocument()
    await user.type(screen.getByLabelText('Adresse de réception'), 'moi@exemple.bf')
    await user.click(screen.getByRole('button', { name: 'Envoyer un e-mail de test' }))
    expect(await screen.findByText("Échec de l'envoi")).toBeInTheDocument()
    expect(screen.getByText('Serveur injoignable : vérifiez MAIL_HOST.')).toBeInTheDocument()
    await waitFor(() => {
      expect(corpsJson(appels.find((a) => a.url.endsWith('/admin/courriel/test')))).toEqual({ destinataire: 'moi@exemple.bf' })
    })
  })
})
