import { useEffect } from 'react'
import type { Preferences } from '@/features/auth/types'
import { appliquerTheme } from '@/lib/theme'

export const PREFERENCES_DEFAUT: Preferences = { theme: 'systeme', langue: 'fr', densite: 'confortable', menu_replie: false, notifications_courriel: false, son_notifications: false }

/** Applique le thème (clair, sombre ou celui du système) et la densité choisis par l'utilisateur. */
export function useAppliquerPreferences(preferences: Preferences | undefined) {
  const theme = preferences?.theme ?? 'systeme'
  const densite = preferences?.densite ?? 'confortable'
  useEffect(() => {
    document.documentElement.dataset.densite = densite
  }, [densite])
  useEffect(() => {
    if (theme !== 'systeme') {
      appliquerTheme(theme === 'sombre' ? 'dark' : 'light')
      return
    }
    const requete = window.matchMedia('(prefers-color-scheme: dark)')
    const suivre = () => {
      appliquerTheme(requete.matches ? 'dark' : 'light')
    }
    suivre()
    requete.addEventListener('change', suivre)
    return () => {
      requete.removeEventListener('change', suivre)
    }
  }, [theme])
}
