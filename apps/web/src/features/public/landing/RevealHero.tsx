import { ArrowRight, Play } from 'lucide-react'
import {
  motion,
  useMotionValue,
  useReducedMotion,
  useScroll,
  useSpring,
  useTransform,
  type MotionValue,
} from 'motion/react'
import {
  useLayoutEffect,
  useRef,
  useState,
  type PointerEvent,
  type ReactNode,
  type RefObject,
} from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { AppWindow } from './AppWindow.tsx'
import { EASE } from './motion.ts'
import { AdsPanel, ApprovalPanel, InboxPanel, ReachPanel } from './panels.tsx'

const WINDOW_W = 1180
const WINDOW_H = 660

/** Glass callouts over the window's corners: position on its frame, depth, and how far they fly. */
const SATELLITES = [
  { id: 'inbox', left: -40, top: 130, z: 120, fly: -28, node: <InboxPanel /> },
  { id: 'reach', left: 930, top: -50, z: 150, fly: 28, node: <ReachPanel /> },
  { id: 'approval', left: -30, top: 505, z: 160, fly: -24, node: <ApprovalPanel approved /> },
  { id: 'ads', left: 960, top: 520, z: 130, fly: 30, node: <AdsPanel /> },
] as const

/** Largest scale at which the window fits the stage when it lands flat (capped at 1). */
function useFitScale(ref: RefObject<HTMLElement | null>) {
  const [fit, setFit] = useState({ scale: 0.8, vh: 900 })
  useLayoutEffect(() => {
    const el = ref.current
    if (!el) return
    const measure = () => {
      const { width, height } = el.getBoundingClientRect()
      setFit({
        // From tablet up, leave room at the sides for the callouts that hang off the frame. On phones
        // the screen lands wider than the viewport (cropped at the sides) so it stays readable.
        scale: Math.min(
          1,
          (width >= 768 ? width * 0.8 : width * 1.55) / WINDOW_W,
          (height * 0.74) / WINDOW_H,
        ),
        vh: height,
      })
    }
    measure()
    const ro = new ResizeObserver(measure)
    ro.observe(el)
    return () => ro.disconnect()
  }, [ref])
  return fit
}

/**
 * The opening: an Apple-style product reveal. A huge headline sits over a giant AutoCanvas screen
 * that starts tilted far back; as the visitor scrolls (the hero is pinned for ~1.3 screens) the
 * screen rotates flat, rises and grows, glass panels fly out around it at different depths, and the
 * headline lifts away. Reduced motion shows the finished, flat composition without pinning.
 */
export function RevealHero({ onDemo }: { onDemo: () => void }) {
  const { t } = useTranslation()
  const reduce = useReducedMotion() ?? false
  const sectionRef = useRef<HTMLElement>(null)
  const stageRef = useRef<HTMLDivElement>(null)
  const { scale: fit, vh } = useFitScale(stageRef)

  const { scrollYProgress: p } = useScroll({
    target: sectionRef,
    offset: ['start start', 'end end'],
  })
  const px = useSpring(useMotionValue(0), { stiffness: 60, damping: 18 })
  const py = useSpring(useMotionValue(0), { stiffness: 60, damping: 18 })

  const tilt = useTransform(p, [0, 0.62], [52, 0])
  const rotateX = useTransform(() => tilt.get() - py.get() * 6)
  const rotateY = useTransform(() => px.get() * 8)
  const y = useTransform(p, [0, 0.62], [vh * 0.58, 0])
  const scale = useTransform(p, [0, 0.62, 1], [fit * 0.9, fit, fit * 1.02])
  const textOpacity = useTransform(p, [0, 0.32], [1, 0])
  const textY = useTransform(p, [0, 0.32], [0, -90])
  const satOpacity = useTransform(p, [0.18, 0.5], [0, 1])
  const flyT = useTransform(p, [0.18, 0.62], [0, 1])
  const bloom = useTransform(p, [0, 0.62], [0.55, 1])

  const onPointerMove = (e: PointerEvent<HTMLElement>) => {
    if (reduce || e.pointerType === 'touch') return
    const r = e.currentTarget.getBoundingClientRect()
    px.set((e.clientX - r.left) / r.width - 0.5)
    py.set((e.clientY - r.top) / r.height - 0.5)
  }

  const reveal = (delay: number) =>
    reduce
      ? {}
      : {
          initial: { opacity: 0, y: 26, filter: 'blur(12px)' },
          animate: { opacity: 1, y: 0, filter: 'blur(0px)' },
          transition: { duration: 1.1, delay, ease: EASE },
        }

  const title = `${t('public.landing.hero.line1')} ${t('public.landing.hero.line2')}`

  const headline = (
    <div className="relative z-20 mx-auto max-w-7xl px-5 text-center md:px-8">
      <motion.span
        {...reveal(0.05)}
        className="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.05] px-3.5 py-1 font-mono text-[11px] tracking-[0.14em] text-white/70 uppercase backdrop-blur"
      >
        <span
          aria-hidden
          className="size-1.5 rounded-full bg-gradient-to-r from-indigo-400 to-fuchsia-400 shadow-[0_0_10px_2px] shadow-fuchsia-500/70"
        />
        {t('public.landing.hero.eyebrow')}
      </motion.span>
      <h1
        id="hero-title"
        // Two animated lines; name the heading with the whole sentence.
        aria-label={title}
        className="hero-title mt-6 text-[clamp(2.6rem,6.9vw,6.9rem)] leading-[0.94] font-semibold tracking-[-0.055em] text-white"
      >
        <motion.span {...reveal(0.18)} className="block">
          {t('public.landing.hero.line1')}
        </motion.span>{' '}
        <motion.span
          {...reveal(0.34)}
          className="block bg-gradient-to-r from-indigo-300 via-fuchsia-300 to-amber-200 bg-clip-text pb-[0.08em] text-transparent"
        >
          {t('public.landing.hero.line2')}
        </motion.span>
      </h1>
      <motion.p
        {...reveal(0.55)}
        className="mx-auto mt-6 max-w-2xl text-[16.5px] leading-relaxed text-white/65 md:text-lg"
      >
        {t('public.landing.hero.subhead')}
      </motion.p>
      <motion.div
        {...reveal(0.72)}
        className="mt-9 flex flex-wrap items-center justify-center gap-3"
      >
        <Link
          to="/sign-up"
          className="group inline-flex h-12 items-center gap-2 rounded-full bg-white px-6 text-[15px] font-semibold text-[#07071a] shadow-[0_0_50px_-6px] shadow-fuchsia-400/70 transition-transform hover:scale-[1.03] active:scale-[0.98]"
        >
          {t('public.landing.hero.primaryCta')}
          <ArrowRight
            aria-hidden
            className="size-4 transition-transform group-hover:translate-x-0.5"
          />
        </Link>
        <button
          type="button"
          onClick={onDemo}
          className="group inline-flex h-12 items-center gap-2.5 rounded-full border border-white/15 bg-white/[0.06] px-6 text-[15px] font-medium text-white backdrop-blur transition-colors hover:border-white/30 hover:bg-white/[0.1]"
        >
          <span aria-hidden className="relative flex size-2">
            <span className="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-70" />
            <span className="relative inline-flex size-2 rounded-full bg-emerald-400" />
          </span>
          {t('public.landing.hero.demoCta')}
          <Play aria-hidden className="size-3.5 fill-current opacity-70" />
        </button>
      </motion.div>
      <motion.p
        {...reveal(0.85)}
        className="mt-4 font-mono text-[11.5px] tracking-wide text-white/45"
      >
        {t('public.landing.hero.demoNote')}
      </motion.p>
    </div>
  )

  const product = (
    <div className="[perspective:1800px]">
      <motion.div
        style={reduce ? { scale: fit } : { rotateX, rotateY, y, scale, transformOrigin: '50% 30%' }}
        className="relative [transform-style:preserve-3d]"
        initial={reduce ? false : { opacity: 0 }}
        animate={{ opacity: 1 }}
        transition={{ duration: 1.4, delay: 0.6, ease: EASE }}
      >
        <AppWindow />
        {SATELLITES.map((s) => (
          <Satellite key={s.id} {...s} opacity={satOpacity} flyT={flyT} reduce={reduce} />
        ))}
      </motion.div>
    </div>
  )

  if (reduce) {
    return (
      <section
        data-theme="dark"
        aria-labelledby="hero-title"
        className="relative overflow-hidden bg-[#030308] pt-28 pb-20 text-white"
      >
        <Atmosphere />
        {headline}
        <div
          ref={stageRef}
          aria-hidden
          className="relative mt-14 flex h-[70vh] items-center justify-center"
        >
          {product}
        </div>
      </section>
    )
  }

  return (
    <section
      ref={sectionRef}
      data-theme="dark"
      aria-labelledby="hero-title"
      onPointerMove={onPointerMove}
      onPointerLeave={() => {
        px.set(0)
        py.set(0)
      }}
      className="relative h-[230vh] bg-[#030308] text-white"
    >
      <div className="sticky top-0 h-dvh overflow-hidden">
        <Atmosphere bloom={bloom} />
        <motion.div
          style={{ opacity: textOpacity, y: textY }}
          className="relative z-20 pt-24 md:pt-28"
        >
          {headline}
        </motion.div>
        <div
          ref={stageRef}
          aria-hidden
          className="absolute inset-0 z-10 flex items-center justify-center pt-12"
        >
          {product}
        </div>
      </div>
    </section>
  )
}

function Satellite({
  left,
  top,
  z,
  fly,
  node,
  opacity,
  flyT,
  reduce,
}: {
  left: number
  top: number
  z: number
  fly: number
  node: ReactNode
  opacity: MotionValue<number>
  flyT: MotionValue<number>
  reduce: boolean
}) {
  const x = useTransform(flyT, (v) => fly * v)
  return (
    <motion.div
      className="absolute hidden md:block"
      style={{
        left,
        top,
        z,
        x: reduce ? fly : x,
        opacity: reduce ? 1 : opacity,
      }}
    >
      <div className="animate-[ac-bob_8s_ease-in-out_infinite]">{node}</div>
    </motion.div>
  )
}

/** Deep-space backdrop: a bloom of light under the product, drifting colour, grain and vignette. */
function Atmosphere({ bloom }: { bloom?: MotionValue<number> }) {
  return (
    <div aria-hidden className="pointer-events-none absolute inset-0">
      <motion.div
        style={bloom ? { opacity: bloom } : undefined}
        className="absolute top-[58%] left-1/2 h-[46rem] w-[90rem] -translate-1/2 rounded-full bg-[radial-gradient(closest-side,rgb(99_102_241/0.45),rgb(217_70_239/0.18)_55%,transparent)]"
      />
      <div className="absolute -top-56 left-1/2 h-[34rem] w-[60rem] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgb(129_140_248/0.28),transparent)]" />
      <div className="absolute top-[35%] -left-48 size-[34rem] rounded-full bg-[radial-gradient(closest-side,rgb(217_70_239/0.2),transparent)] animate-[ac-orb_18s_ease-in-out_infinite]" />
      <div className="absolute top-[55%] -right-48 size-[30rem] rounded-full bg-[radial-gradient(closest-side,rgb(245_158_11/0.14),transparent)] animate-[ac-orb_22s_ease-in-out_infinite_reverse]" />
      <div className="film-grain absolute -inset-[10%] opacity-[0.05] mix-blend-overlay animate-[ac-grain_1.2s_steps(4)_infinite]" />
      <div className="absolute inset-0 bg-[radial-gradient(ellipse_at_center,transparent_55%,rgb(0_0_0/0.7)_100%)]" />
    </div>
  )
}
