import {
  motion,
  useMotionValueEvent,
  useReducedMotion,
  useScroll,
  useTransform,
  type MotionValue,
} from 'motion/react'
import { useRef, useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { EASE } from './motion.ts'
import { AdsPanel, AiDraftPanel, ApprovalPanel, DashboardPanel, ReachPanel } from './panels.tsx'

const STEPS = ['plan', 'create', 'approve', 'publish'] as const

/** Scroll progress → story step: -1 while the stack assembles, then four equal stages. */
function stepAt(progress: number): number {
  if (progress < 0.08) return -1
  return Math.min(3, Math.floor((progress - 0.08) / 0.22))
}

/**
 * Second scene: the product as an exploded isometric stack. Four glass plates — plan, create with
 * AI, approve, publish — start stacked; scrolling spreads them apart in depth and lifts each in turn,
 * bringing its content to life. About 2.6 screens long. Reduced motion shows the finished stack.
 */
export function ExplodedStackScene() {
  const { t } = useTranslation()
  const reduce = useReducedMotion() ?? false
  const ref = useRef<HTMLElement>(null)
  const { scrollYProgress } = useScroll({ target: ref, offset: ['start start', 'end end'] })
  const [step, setStep] = useState(-1)
  useMotionValueEvent(scrollYProgress, 'change', (v) => {
    const next = stepAt(v)
    setStep((cur) => (cur === next ? cur : next))
  })

  const spread = useTransform(scrollYProgress, [0, 0.22], [30, 165])
  const spin = useTransform(scrollYProgress, [0, 1], [-42, -30])

  const shown = reduce ? 3 : step
  const current = shown >= 0 ? STEPS[shown] : undefined

  const plates: Record<(typeof STEPS)[number], ReactNode> = {
    plan: <DashboardPanel live={shown >= 3} focus={shown === 1 || shown === 2} />,
    create: <AiDraftPanel typing={shown >= 1} instant={reduce || shown >= 2} />,
    approve: <ApprovalPanel approved={shown >= 2} />,
    publish: (
      <div className="flex items-start gap-4">
        <ReachPanel draw={shown >= 3} />
        <AdsPanel />
      </div>
    ),
  }

  const steps = (
    <ol className="mt-8 flex flex-col gap-1">
      {STEPS.map((key, i) => {
        const active = shown === i
        const done = shown > i
        return (
          <li
            key={key}
            aria-current={active ? 'step' : undefined}
            className={`relative py-2.5 ps-5 transition-opacity duration-500 ${active ? 'opacity-100' : done ? 'opacity-60' : 'opacity-35'}`}
          >
            <span
              aria-hidden
              className={`absolute inset-y-1 start-0 w-0.5 rounded-full transition-colors duration-500 ${active ? 'bg-gradient-to-b from-indigo-400 via-fuchsia-400 to-amber-300' : 'bg-white/15'}`}
            />
            <span className="font-mono text-[10.5px] text-white/45 tabular">
              {String(i + 1).padStart(2, '0')}
            </span>
            <h3 className="text-[16px] font-semibold tracking-tight text-white">
              {t(`public.landing.scene.steps.${key}.title`)}
            </h3>
            <p className="mt-0.5 text-[13.5px] leading-relaxed text-white/60">
              {t(`public.landing.scene.steps.${key}.body`)}
            </p>
          </li>
        )
      })}
    </ol>
  )

  const header = (
    <div className="max-w-md">
      <p className="font-mono text-[11px] tracking-[0.14em] text-fuchsia-300 uppercase">
        {t('public.landing.scene.eyebrow')}
      </p>
      <h2
        id="studio-scene-title"
        className="mt-3 text-[clamp(2.3rem,4.6vw,3.9rem)] leading-[0.98] font-semibold tracking-[-0.045em] text-white"
      >
        {t('public.landing.scene.title')}
      </h2>
      <p className="mt-3 text-[15px] leading-relaxed text-white/60">
        {t('public.landing.scene.lead')}
      </p>
    </div>
  )

  const stack = (
    <div aria-hidden className="relative h-[320px] sm:h-[440px] lg:h-[580px]">
      <div className="absolute top-1/2 left-1/2 h-[760px] w-[760px] -translate-1/2 scale-[0.38] sm:scale-[0.58] lg:scale-[0.7] xl:scale-[0.8]">
        <div className="absolute inset-0 [perspective:2200px]">
          <motion.div
            style={{ rotateX: 56, rotateZ: reduce ? -34 : spin, y: 270 }}
            className="absolute inset-0 [transform-style:preserve-3d]"
          >
            {STEPS.map((key, i) => (
              <Plate
                key={key}
                index={i}
                spread={spread}
                reduce={reduce}
                active={shown === i}
                lit={shown >= i}
              >
                {plates[key]}
              </Plate>
            ))}
          </motion.div>
        </div>
      </div>
    </div>
  )

  if (reduce) {
    return (
      <section
        data-theme="dark"
        aria-labelledby="studio-scene-title"
        className="bg-[#030308] py-20 md:py-28"
      >
        <div className="mx-auto grid max-w-6xl items-center gap-10 px-5 md:px-8 lg:grid-cols-[minmax(0,4fr)_minmax(0,7fr)]">
          <div>
            {header}
            {steps}
          </div>
          {stack}
        </div>
      </section>
    )
  }

  return (
    <section
      ref={ref}
      data-theme="dark"
      aria-labelledby="studio-scene-title"
      className="relative h-[260vh] bg-[#030308]"
    >
      <div className="sticky top-0 flex h-dvh items-center overflow-hidden">
        <div
          aria-hidden
          className="pointer-events-none absolute top-1/2 left-[64%] size-[52rem] -translate-1/2 rounded-full bg-[radial-gradient(closest-side,rgb(139_92_246/0.34),rgb(217_70_239/0.12)_55%,transparent)]"
        />
        <div className="relative mx-auto grid w-full max-w-6xl items-center gap-6 px-5 pt-16 md:px-8 lg:grid-cols-[minmax(0,4fr)_minmax(0,7fr)] lg:gap-10">
          <div>
            {header}
            <div className="hidden lg:block">{steps}</div>
            <p className="mt-4 min-h-[3em] text-[14px] text-white lg:hidden">
              {current && (
                <>
                  <span className="font-semibold">
                    {t(`public.landing.scene.steps.${current}.title`)}
                  </span>
                  {' — '}
                  <span className="text-white/60">
                    {t(`public.landing.scene.steps.${current}.body`)}
                  </span>
                </>
              )}
            </p>
          </div>
          {stack}
        </div>
      </div>
    </section>
  )
}

/** One glass plate of the stack, raised to its depth; the active plate lifts and glows. */
function Plate({
  index,
  spread,
  reduce,
  active,
  lit,
  children,
}: {
  index: number
  spread: MotionValue<number>
  reduce: boolean
  active: boolean
  lit: boolean
  children: ReactNode
}) {
  const { t } = useTranslation()
  const z = useTransform(spread, (s) => index * s)
  const key = STEPS[index] ?? 'plan'
  return (
    <motion.div
      style={{ z: reduce ? index * 165 : z }}
      className="absolute top-1/2 left-1/2 h-[400px] w-[720px] -translate-1/2 [transform-style:preserve-3d]"
    >
      <motion.div
        initial={false}
        animate={{
          z: active ? 70 : 0,
          rotateX: active ? -24 : 0,
          opacity: lit || reduce ? 1 : 0.3,
        }}
        transition={{ duration: 0.8, ease: EASE }}
        style={{ transformOrigin: '50% 100%' }}
        className={`absolute inset-0 rounded-[28px] transition-shadow duration-700 ${
          active
            ? 'shadow-[0_0_140px_-10px_rgb(217_70_239/0.6),0_0_60px_-20px_rgb(99_102_241/0.8)]'
            : 'shadow-[0_30px_60px_-30px_rgb(0_0_0/0.9)]'
        }`}
      >
        {/* Active plate: a light sweeps around its rim. */}
        {active && <span className="light-sweep absolute inset-0 rounded-[28px]" />}
        <div
          className={`absolute flex items-center justify-center rounded-[26.5px] transition-colors duration-700 ${
            active
              ? 'inset-[1.5px] bg-[#0e0c26]'
              : 'inset-0 border border-white/[0.09] bg-[#0b0b1a]/55'
          }`}
        >
          <span className="absolute top-4 left-5 font-mono text-[12px] tracking-[0.14em] text-white/60 uppercase">
            {String(index + 1).padStart(2, '0')} · {t(`public.landing.scene.steps.${key}.title`)}
          </span>
          {children}
        </div>
      </motion.div>
    </motion.div>
  )
}
