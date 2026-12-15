import { useEffect } from 'react'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'

/**
 * Applies a white-label accent colour. It was checked for white text at 4.5:1 or more, which holds
 * on light surfaces; the dark theme keeps its own accent (tokens.css).
 */
export function useBrandAccent() {
  const { active } = useWorkspace()
  const accent = active.branding?.accent_color ?? null

  useEffect(() => {
    const root = document.documentElement
    if (!accent) return
    root.style.setProperty('--brand-accent', accent)
    root.dataset.brandAccent = ''
    return () => {
      root.style.removeProperty('--brand-accent')
      delete root.dataset.brandAccent
    }
  }, [accent])
}
