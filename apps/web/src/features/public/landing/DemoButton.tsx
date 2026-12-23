import { motion, useMotionValue, useReducedMotion, useSpring } from 'motion/react'
import type { PointerEvent } from 'react'
import { cn } from '../../../lib/cn.ts'

/**
 * The "Try the live demo" button (D-236): a live dot, a gentle magnetic pull toward the pointer and
 * a shimmer on hover. `tone="night"` for the dark sections.
 */
export function DemoButton({
  onClick,
  label,
  tone = 'day',
  size = 'md',
}: {
  onClick: () => void
  label: string
  tone?: 'day' | 'night'
  size?: 'md' | 'lg'
}) {
  const reduced = useReducedMotion()
  const x = useSpring(useMotionValue(0), { stiffness: 260, damping: 18 })
  const y = useSpring(useMotionValue(0), { stiffness: 260, damping: 18 })
  const pull = (event: PointerEvent<HTMLButtonElement>) => {
    if (reduced) return
    const rect = event.currentTarget.getBoundingClientRect()
    x.set((event.clientX - rect.left - rect.width / 2) * 0.18)
    y.set((event.clientY - rect.top - rect.height / 2) * 0.25)
  }
  const release = () => {
    x.set(0)
    y.set(0)
  }

  return (
    <motion.button
      type="button"
      onClick={onClick}
      onPointerMove={pull}
      onPointerLeave={release}
      style={{ x, y }}
      whileTap={reduced ? undefined : { scale: 0.97 }}
      className={cn(
        'group relative inline-flex items-center gap-2.5 overflow-hidden rounded-control border font-semibold transition-colors',
        size === 'lg' ? 'h-13 px-6 text-[16px]' : 'h-11 px-5 text-[15px]',
        tone === 'night'
          ? 'border-white/20 bg-white text-[#0b0f17] hover:bg-white/90'
          : 'border-border-strong bg-surface text-fg hover:bg-surface-muted',
      )}
    >
      <span aria-hidden className="relative flex size-2">
        {!reduced && (
          <span className="absolute inline-flex size-full animate-ping rounded-full bg-success opacity-60" />
        )}
        <span className="relative inline-flex size-2 rounded-full bg-success" />
      </span>
      {label}
      {!reduced && (
        <span
          aria-hidden
          className="pointer-events-none absolute inset-y-0 -left-1/2 w-1/2 -skew-x-12 bg-gradient-to-r from-transparent via-white/40 to-transparent opacity-0 transition-[left,opacity] duration-700 group-hover:left-[120%] group-hover:opacity-100"
        />
      )}
    </motion.button>
  )
}
