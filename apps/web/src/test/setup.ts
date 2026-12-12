import '@testing-library/jest-dom/vitest'
import { cleanup, configure } from '@testing-library/react'
import { afterEach, beforeEach, vi } from 'vitest'
import '../i18n/index.ts'

// Full-app tests render the shell after several mocked requests; under parallel load the default
// 1s wait for elements to appear is too tight. Assertions still fail fast when something is wrong.
configure({ asyncUtilTimeout: 5000 })

// --- Browser APIs jsdom lacks, needed by Radix and cmdk -------------------------------------

type Listener = (event: MediaQueryListEvent) => void
const mediaListeners = new Map<string, Set<Listener>>()
const mediaState = { dark: false, reducedMotion: false, width: 1280 }

function matches(query: string): boolean {
  if (query.includes('prefers-color-scheme: dark')) return mediaState.dark
  if (query.includes('prefers-reduced-motion')) return mediaState.reducedMotion
  const min = /min-width:\s*(\d+)px/.exec(query)
  if (min?.[1]) return mediaState.width >= Number(min[1])
  return false
}

window.matchMedia = (query: string) =>
  ({
    media: query,
    get matches() {
      return matches(query)
    },
    onchange: null,
    addEventListener: (_: string, listener: Listener) => {
      if (!mediaListeners.has(query)) mediaListeners.set(query, new Set())
      mediaListeners.get(query)?.add(listener)
    },
    removeEventListener: (_: string, listener: Listener) =>
      mediaListeners.get(query)?.delete(listener),
    addListener: () => {},
    removeListener: () => {},
    dispatchEvent: () => true,
  }) as unknown as MediaQueryList

/** Test helper: change emulated media features and notify listeners. */
export function setMedia(next: Partial<typeof mediaState>) {
  Object.assign(mediaState, next)
  for (const [query, listeners] of mediaListeners) {
    for (const listener of listeners)
      listener({ matches: matches(query), media: query } as MediaQueryListEvent)
  }
}

class ResizeObserverStub {
  observe() {}
  unobserve() {}
  disconnect() {}
}
window.ResizeObserver ??= ResizeObserverStub as unknown as typeof ResizeObserver
Element.prototype.scrollIntoView ??= function scrollIntoView() {}
Element.prototype.hasPointerCapture ??= () => false
Element.prototype.releasePointerCapture ??= () => {}

beforeEach(() => {
  mediaState.dark = false
  mediaState.reducedMotion = false
  mediaState.width = 1280
  window.localStorage.clear()
  document.documentElement.removeAttribute('data-theme')
})

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})
