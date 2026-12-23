import { motion, useReducedMotion, useScroll, useTransform } from 'motion/react'
import { useEffect, useRef, type ReactNode } from 'react'

const DAY = '#fafaf9'
const NIGHT = '#0b0f17'
/** Fixed star positions (percent), so the sky is the same on every visit. */
const STARS = [
  [8, 30],
  [17, 62],
  [26, 18],
  [35, 74],
  [44, 40],
  [53, 12],
  [61, 66],
  [70, 28],
  [79, 80],
  [88, 46],
  [94, 16],
] as const

/**
 * The landing page's night (D-236): the page deepens from day to navy as you scroll into the
 * product story, stays dark through the clips and demo teaser, then turns back to day. Content
 * inside is rendered with the dark theme tokens. Reports when it sits under the header.
 */
export function NightBlock({
  children,
  onUnderHeader,
}: {
  children: ReactNode
  onUnderHeader: (night: boolean) => void
}) {
  const reduced = useReducedMotion()
  const ref = useRef<HTMLDivElement>(null)
  const dusk = useRef<HTMLDivElement>(null)
  const { scrollYProgress } = useScroll({ target: dusk, offset: ['start end', 'end start'] })
  const starOpacity = useTransform(scrollYProgress, [0.3, 0.9], [0, 1])

  useEffect(() => {
    const check = () => {
      const box = ref.current?.getBoundingClientRect()
      if (!box) return
      // The header is 64px tall: it is "night" once the dark part (past the dusk fade) is under it.
      const fade = window.innerHeight * 0.3
      onUnderHeader(box.top + fade < 64 && box.bottom - fade > 32)
    }
    check()
    window.addEventListener('scroll', check, { passive: true })
    window.addEventListener('resize', check)
    return () => {
      window.removeEventListener('scroll', check)
      window.removeEventListener('resize', check)
    }
  }, [onUnderHeader])

  return (
    <div
      ref={ref}
      data-theme="dark"
      className="relative text-fg"
      style={{ backgroundColor: NIGHT }}
    >
      <div
        ref={dusk}
        aria-hidden
        className="relative h-[60vh] overflow-hidden"
        style={{
          backgroundImage: `linear-gradient(to bottom, ${DAY}, #e9e4dc 22%, #3a3446 55%, ${NIGHT})`,
        }}
      >
        {STARS.map(([left, top], i) => (
          <motion.span
            key={i}
            className="absolute size-[3px] rounded-full bg-white"
            style={{
              left: `${left}%`,
              top: `${45 + top / 2}%`,
              opacity: reduced ? 0.6 : starOpacity,
            }}
          />
        ))}
      </div>
      {children}
      <div
        aria-hidden
        className="h-[45vh]"
        style={{
          backgroundImage: `linear-gradient(to bottom, ${NIGHT}, #3a3446 45%, #e9e4dc 78%, ${DAY})`,
        }}
      />
    </div>
  )
}
