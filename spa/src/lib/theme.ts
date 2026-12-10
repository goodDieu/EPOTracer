export type Theme = 'light' | 'dark'

const CLE = 'epotracer.theme'

export function themeCourant(): Theme {
  return document.documentElement.classList.contains('dark') ? 'dark' : 'light'
}

export function appliquerTheme(theme: Theme): void {
  document.documentElement.classList.toggle('dark', theme === 'dark')
  try {
    localStorage.setItem(CLE, theme)
  } catch {
    // Stockage indisponible (navigation privée) : le thème reste valable pour la session.
  }
}
