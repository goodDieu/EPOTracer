import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import auth from '@/features/auth/locales/fr.json'
import dashboard from '@/features/dashboard/locales/fr.json'
import common from '@/locales/fr.json'

export const ressources = { fr: { common, auth, dashboard } } as const

void i18n.use(initReactI18next).init({
  lng: 'fr',
  fallbackLng: 'fr',
  defaultNS: 'common',
  ns: ['common', 'auth', 'dashboard'],
  resources: ressources,
  interpolation: { escapeValue: false },
  initAsync: false,
})

export default i18n
