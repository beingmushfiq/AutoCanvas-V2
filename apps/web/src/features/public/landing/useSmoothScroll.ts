import Lenis from 'lenis'
import { useReducedMotion } from 'motion/react'
import { useEffect } from 'react'

/**
 * Lenis smooth scrolling for the landing page only (D-236). It drives the native scroll position,
 * so scroll-linked animations keep working; off entirely for people who ask for reduced motion.
 */
export function useSmoothScroll() {
  const reduced = useReducedMotion()
  useEffect(() => {
    if (reduced) return
    const lenis = new Lenis({ lerp: 0.1, wheelMultiplier: 0.9, anchors: true })
    let frame = 0
    const loop = (time: number) => {
      lenis.raf(time)
      frame = requestAnimationFrame(loop)
    }
    frame = requestAnimationFrame(loop)
    // Pause while a dialog (the demo launcher) locks the page's scroll.
    const lock = new MutationObserver(() => {
      if (document.body.hasAttribute('data-scroll-locked')) lenis.stop()
      else lenis.start()
    })
    lock.observe(document.body, { attributes: true, attributeFilter: ['data-scroll-locked'] })
    return () => {
      lock.disconnect()
      cancelAnimationFrame(frame)
      lenis.destroy()
    }
  }, [reduced])
}
