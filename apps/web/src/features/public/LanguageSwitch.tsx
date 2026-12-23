import { useTranslation } from 'react-i18next'
import { setLocale, supportedLocales, type Locale } from '../../i18n/index.ts'

const LABEL_KEYS = { en: 'public.nav.langEn', bn: 'public.nav.langBn' } as const

/** EN | বাংলা switch for the public pages; the choice is remembered on this device. */
export function LanguageSwitch() {
  const { t, i18n } = useTranslation()
  const current: Locale = i18n.language === 'bn' ? 'bn' : 'en'

  return (
    <div
      role="group"
      aria-label={t('public.nav.language')}
      className="flex items-center rounded-control border border-border p-0.5 text-[12.5px]"
    >
      {supportedLocales.map((locale) => (
        <button
          key={locale}
          type="button"
          lang={locale}
          aria-pressed={current === locale}
          onClick={() => setLocale(locale)}
          className={`h-7 rounded-[7px] px-2 font-medium transition-colors ${
            current === locale ? 'bg-fg text-canvas' : 'text-fg-muted hover:text-fg'
          }`}
        >
          {t(LABEL_KEYS[locale])}
        </button>
      ))}
    </div>
  )
}
