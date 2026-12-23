import { motion, useReducedMotion } from 'motion/react'
import type { ReactNode } from 'react'

/**
 * Route change: a short opacity fade so the new page doesn't pop in (DESIGN_CONTRACT §3, 150ms).
 * No movement; nothing at all for people who ask for reduced motion.
 */
export function PageTransition({
  children,
  className,
}: {
  children: ReactNode
  className?: string
}) {
  const reduced = useReducedMotion()
  return (
    <motion.div
      initial={reduced ? false : { opacity: 0 }}
      animate={{ opacity: 1 }}
      transition={{ duration: 0.15, ease: 'easeOut' }}
      className={className}
    >
      {children}
    </motion.div>
  )
}
