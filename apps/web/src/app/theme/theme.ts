import { readStored, writeStored } from '../../lib/storage.ts'

export type ThemePreference = 'system' | 'light' | 'dark'
export type ResolvedTheme = 'light' | 'dark'

/** Also read by the inline script in index.html; keep the key in sync. */
export const THEME_STORAGE_KEY = 'autocanvas.theme'

export function readThemePreference(): ThemePreference {
  const stored = readStored(THEME_STORAGE_KEY)
  return stored === 'light' || stored === 'dark' || stored === 'system' ? stored : 'system'
}

export function storeThemePreference(preference: ThemePreference): void {
  writeStored(THEME_STORAGE_KEY, preference)
}

export function systemTheme(): ResolvedTheme {
  return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
}

export function resolveTheme(preference: ThemePreference): ResolvedTheme {
  return preference === 'system' ? systemTheme() : preference
}

/** Applies the theme to <html>, with a brief colour transition unless reduced motion is set. */
export function applyTheme(theme: ResolvedTheme, { animate }: { animate: boolean }): void {
  const root = document.documentElement
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (animate && !reduceMotion) {
    root.classList.add('theme-transition')
    window.setTimeout(() => root.classList.remove('theme-transition'), 260)
  }
  root.dataset.theme = theme
}
