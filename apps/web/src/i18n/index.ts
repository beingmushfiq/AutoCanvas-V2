import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import en from './locales/en.json'

export const defaultNS = 'translation'
export const resources = { en: { translation: en } } as const

/** Locales the interface can render. Bangla (bn) is added before launch (docs/DECISIONS.md). */
export const supportedLocales = ['en'] as const

void i18n.use(initReactI18next).init({
  resources,
  lng: 'en',
  fallbackLng: 'en',
  defaultNS,
  interpolation: { escapeValue: false }, // React already escapes rendered values.
  returnNull: false,
})

i18n.on('languageChanged', (lng) => {
  document.documentElement.lang = lng
  document.documentElement.dir = i18n.dir(lng)
})

export default i18n
