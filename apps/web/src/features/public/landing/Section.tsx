import { motion } from 'motion/react'
import { useRef, type PointerEvent, type ReactNode } from 'react'
import { EASE } from './motion.ts'

/** Fades and lifts its children into view once, as the visitor scrolls to them. */
export function Reveal({
  children,
  className = '',
  delay = 0,
}: {
  children: ReactNode
  className?: string
  delay?: number
}) {
  return (
    <motion.div
      className={className}
      initial={{ opacity: 0, y: 28 }}
      whileInView={{ opacity: 1, y: 0 }}
      viewport={{ once: true, margin: '-80px' }}
      transition={{ duration: 0.8, delay, ease: EASE }}
    >
      {children}
    </motion.div>
  )
}

/** The eyebrow, heading and lead that open each landing section. */
export function SectionHeading({
  id,
  eyebrow,
  title,
  lead,
  center = false,
}: {
  id: string
  eyebrow: string
  title: string
  lead?: string
  center?: boolean
}) {
  return (
    <Reveal className={center ? 'mx-auto max-w-3xl text-center' : 'max-w-3xl'}>
      <p className="font-mono text-[11px] font-medium tracking-[0.18em] text-indigo-300/80 uppercase">
        {eyebrow}
      </p>
      <h2
        id={id}
        className="section-title mt-4 text-[clamp(2.1rem,4.4vw,3.6rem)] leading-[1.02] font-semibold tracking-[-0.045em] text-balance text-white"
      >
        {title}
      </h2>
      {lead ? (
        <p className="mt-5 text-[clamp(1rem,1.3vw,1.15rem)] leading-relaxed text-pretty text-white/55">
          {lead}
        </p>
      ) : null}
    </Reveal>
  )
}

/** A dark glass card with a soft light that follows the pointer. */
export function SpotlightCard({
  children,
  className = '',
}: {
  children: ReactNode
  className?: string
}) {
  const ref = useRef<HTMLDivElement>(null)
  const move = (event: PointerEvent<HTMLDivElement>) => {
    const el = ref.current
    if (!el) return
    const rect = el.getBoundingClientRect()
    el.style.setProperty('--mx', `${event.clientX - rect.left}px`)
    el.style.setProperty('--my', `${event.clientY - rect.top}px`)
  }
  return (
    <div
      ref={ref}
      onPointerMove={move}
      className={`group relative overflow-hidden rounded-[1.4rem] border border-white/[0.08] bg-gradient-to-b from-white/[0.06] to-white/[0.015] shadow-[inset_0_1px_0_rgb(255_255_255/0.07)] ${className}`}
    >
      <span
        aria-hidden
        className="pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-500 group-hover:opacity-100"
        style={{
          background:
            'radial-gradient(520px circle at var(--mx, 50%) var(--my, 50%), rgb(129 140 248 / 0.14), transparent 42%)',
        }}
      />
      {children}
    </div>
  )
}
