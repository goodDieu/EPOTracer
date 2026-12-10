import '@testing-library/jest-dom/vitest'
import { cleanup } from '@testing-library/react'
import { afterEach } from 'vitest'
import '@/app/i18n'

afterEach(() => {
  cleanup()
  document.cookie.split('; ').forEach((c) => {
    const nom = c.split('=')[0]
    if (nom) document.cookie = `${nom}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`
  })
})

// jsdom ne fournit pas matchMedia : écran de bureau, thème clair.
if (typeof window.matchMedia !== 'function') {
  Object.defineProperty(window, 'matchMedia', {
    writable: true,
    value: (requete: string) => ({
      matches: /min-width:\s*(768|1024)px/.test(requete),
      media: requete,
      onchange: null,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
      addListener: () => undefined,
      removeListener: () => undefined,
      dispatchEvent: () => false,
    }),
  })
}
