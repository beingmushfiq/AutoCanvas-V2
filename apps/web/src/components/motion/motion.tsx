import {
  animate,
  motion,
  useInView,
  useMotionValue,
  useReducedMotion,
  useTransform,
} from 'motion/react'
import { useEffect, useRef, type ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'
import { studioEase } from './motionTokens.ts'

/** Route-level transition wrapper — subtle vertical settle with fast opacity reveal. */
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
      initial={reduced ? false : { opacity: 0, y: 8 }}
      animate={{ opacity: 1, y: 0 }}
      transition={{ duration: 0.24, ease: studioEase }}
      className={className}
    >
      {children}
    </motion.div>
  )
}

/** Staggered editorial entrance container for bento cards, grids, and lists. */
export function StaggerGrid({
  children,
  className,
  stagger = 0.045,
}: {
  children: ReactNode
  className?: string
  stagger?: number
}) {
  const reduced = useReducedMotion()
  return (
    <motion.div
      initial={reduced ? false : 'hidden'}
      animate="visible"
      variants={{
        hidden: {},
        visible: {
          transition: {
            staggerChildren: stagger,
            delayChildren: 0.03,
          },
        },
      }}
      className={className}
    >
      {children}
    </motion.div>
  )
}

export function StaggerItem({ children, className }: { children: ReactNode; className?: string }) {
  const reduced = useReducedMotion()
  return (
    <motion.div
      variants={
        reduced
          ? undefined
          : {
              hidden: { opacity: 0, y: 10 },
              visible: {
                opacity: 1,
                y: 0,
                transition: { duration: 0.32, ease: studioEase },
              },
            }
      }
      className={className}
    >
      {children}
    </motion.div>
  )
}

/**
 * Animated numeric counter for real KPI values (zero fake numbers — only formats what's passed).
 * Uses tabular-nums and respects reduced motion.
 */
export function AnimatedCounter({
  value,
  format,
  className,
}: {
  value: number
  format?: (n: number) => string
  className?: string
}) {
  const reduced = useReducedMotion()
  const ref = useRef<HTMLSpanElement>(null)
  const inView = useInView(ref, { once: true, amount: 0.3 })
  const count = useMotionValue(reduced ? value : 0)
  const display = useTransform(count, (latest) =>
    format ? format(latest) : Math.round(latest).toLocaleString(),
  )

  useEffect(() => {
    if (!inView) return
    if (reduced) {
      count.set(value)
      return
    }
    const controls = animate(count, value, {
      duration: 0.7,
      ease: studioEase,
    })
    return () => controls.stop()
  }, [count, inView, reduced, value])

  return (
    <span ref={ref} className={cn('tabular font-mono', className)}>
      <motion.span>{display}</motion.span>
    </span>
  )
}

/** Architectural drafting-grid backdrop with a subtle amber focal glow. */
export function CanvasGridBackdrop({
  children,
  className,
}: {
  children: ReactNode
  className?: string
}) {
  return (
    <div className={cn('studio-grid relative overflow-hidden', className)}>
      <div
        aria-hidden
        className="pointer-events-none absolute -top-32 -end-28 size-[28rem] rounded-full bg-accent-anchor/12 blur-3xl"
      />
      <div
        aria-hidden
        className="pointer-events-none absolute -bottom-24 -start-24 size-[22rem] rounded-full bg-fg/5 blur-3xl"
      />
      <div className="relative z-10">{children}</div>
    </div>
  )
}

/**
 * Branded overlapping-frame splash & suspense loader modeled directly on symbol-{light,dark}.svg.
 * Draws the two architectural canvas frames with the pulsing Editorial Amber anchor dot.
 */
export function BrandLogoAnimated({
  size = 44,
  label = 'Loading AutoCanvas',
  className,
}: {
  size?: number
  label?: string
  className?: string
}) {
  const reduced = useReducedMotion()
  return (
    <div
      role="status"
      aria-label={label}
      className={cn('inline-flex flex-col items-center justify-center gap-3', className)}
    >
      <svg
        width={size}
        height={size}
        viewBox="0 0 32 32"
        fill="none"
        aria-hidden
        className="overflow-visible"
      >
        <motion.rect
          x="4"
          y="4"
          width="19"
          height="19"
          rx="3"
          stroke="currentColor"
          strokeWidth="1.75"
          className="text-fg"
          initial={reduced ? { pathLength: 1, opacity: 1 } : { pathLength: 0, opacity: 0.3 }}
          animate={
            reduced
              ? { pathLength: 1, opacity: 1 }
              : {
                  pathLength: [0, 1, 1],
                  opacity: [0.35, 1, 0.85],
                }
          }
          transition={{
            duration: 1.5,
            ease: studioEase,
            repeat: Infinity,
            repeatType: 'reverse',
          }}
        />
        <motion.rect
          x="9"
          y="9"
          width="19"
          height="19"
          rx="3"
          stroke="currentColor"
          strokeWidth="1.5"
          className="text-fg/80"
          initial={reduced ? { pathLength: 1, opacity: 1 } : { pathLength: 0, opacity: 0.25 }}
          animate={
            reduced
              ? { pathLength: 1, opacity: 1 }
              : {
                  pathLength: [0, 1, 1],
                  opacity: [0.25, 0.95, 0.75],
                }
          }
          transition={{
            duration: 1.5,
            delay: 0.2,
            ease: studioEase,
            repeat: Infinity,
            repeatType: 'reverse',
          }}
        />
        <motion.circle
          cx="9"
          cy="9"
          r="2.5"
          className="fill-accent-anchor"
          animate={
            reduced
              ? undefined
              : {
                  scale: [1, 1.25, 1],
                  opacity: [0.9, 1, 0.9],
                }
          }
          transition={{
            duration: 1.5,
            ease: 'easeInOut',
            repeat: Infinity,
          }}
          style={{ transformOrigin: '9px 9px' }}
        />
      </svg>
      <span className="sr-only">{label}</span>
    </div>
  )
}
