import { useState } from 'react'
import { Moon, Sun } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { appliquerTheme, themeCourant, type Theme } from '@/lib/theme'

export function ThemeToggle() {
  const { t } = useTranslation()
  const [theme, setTheme] = useState<Theme>(themeCourant)
  const libelle = theme === 'dark' ? t('theme.clair') : t('theme.sombre')

  return (
    <button
      type="button"
      onClick={() => {
        const suivant: Theme = theme === 'dark' ? 'light' : 'dark'
        appliquerTheme(suivant)
        setTheme(suivant)
      }}
      aria-label={libelle}
      title={libelle}
      className="flex size-9 items-center justify-center rounded-lg text-fg-muted hover:bg-surface hover:text-fg"
    >
      {theme === 'dark' ? <Sun aria-hidden className="size-5" /> : <Moon aria-hidden className="size-5" />}
    </button>
  )
}
