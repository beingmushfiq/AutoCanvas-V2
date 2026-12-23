import { useMemo } from 'react'
import { useTranslation } from 'react-i18next'

/** Shared easing for the landing scenes: a soft, cinematic ease-out. */
export const EASE = [0.22, 1, 0.36, 1] as const

/** Weekday names in the visitor's language, from a fixed Monday. */
export function useWeekdays(count: number) {
  const { i18n } = useTranslation()
  return useMemo(() => {
    const fmt = new Intl.DateTimeFormat(i18n.language === 'bn' ? 'bn-BD' : 'en', {
      weekday: 'short',
      timeZone: 'UTC',
    })
    const monday = Date.UTC(2026, 0, 5)
    return Array.from({ length: count }, (_, i) => fmt.format(new Date(monday + i * 864e5)))
  }, [i18n.language, count])
}
