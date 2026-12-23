import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import bn from './locales/bn.json'
import en from './locales/en.json'

export const defaultNS = 'translation'
// English is complete and types every key (i18next.d.ts). Bangla covers the public landing page so
// far; any key it lacks falls back to English.
export const resources = { en: { translation: en }, bn: { translation: bn } } as const

/** Locales the interface can render. */
export const supportedLocales = ['en', 'bn'] as const
export type Locale = (typeof supportedLocales)[number]

const STORAGE_KEY = 'autocanvas.locale'

function storedLocale(): Locale {
  try {
    const saved = window.localStorage.getItem(STORAGE_KEY) ?? ''
    return (supportedLocales as readonly string[]).includes(saved) ? (saved as Locale) : 'en'
  } catch {
    return 'en' // storage unavailable (private mode)
  }
}

/** Switches the interface language and remembers the choice on this device. */
export function setLocale(locale: Locale): void {
  try {
    window.localStorage.setItem(STORAGE_KEY, locale)
  } catch {
    // Not persisted; the switch still applies for this visit.
  }
  void i18n.changeLanguage(locale)
}

// Registered before init so a remembered Bangla choice sets <html lang> on the first render.
i18n.on('languageChanged', (lng) => {
  document.documentElement.lang = lng
  document.documentElement.dir = i18n.dir(lng)
})

void i18n.use(initReactI18next).init({
  resources,
  lng: storedLocale(),
  fallbackLng: 'en',
  defaultNS,
  interpolation: { escapeValue: false }, // React already escapes rendered values.
  returnNull: false,
})

export default i18n
