import { useSyncExternalStore } from 'react'
import { Moon, Sun } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { appliquerTheme, themeCourant, type Theme } from '@/lib/theme'

/** Suit la classe « dark » de la page, quelle que soit l'origine du changement (bouton, préférences, système). */
function abonner(rappel: () => void) {
  const observateur = new MutationObserver(rappel)
  observateur.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
  return () => {
    observateur.disconnect()
  }
}

export function ThemeToggle({ onChange }: { onChange?: (theme: Theme) => void } = {}) {
  const { t } = useTranslation()
  const theme = useSyncExternalStore(abonner, themeCourant, (): Theme => 'light')
  const libelle = theme === 'dark' ? t('theme.clair') : t('theme.sombre')

  return (
    <button
      type="button"
      onClick={() => {
        const suivant: Theme = theme === 'dark' ? 'light' : 'dark'
        appliquerTheme(suivant)
        onChange?.(suivant)
      }}
      aria-label={libelle}
      title={libelle}
      className="flex size-9 items-center justify-center rounded-lg text-fg-muted hover:bg-surface hover:text-fg"
    >
      {theme === 'dark' ? <Sun aria-hidden className="size-5" /> : <Moon aria-hidden className="size-5" />}
    </button>
  )
}
