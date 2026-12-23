import { MousePointer2, Sparkles } from 'lucide-react'
import {
  AnimatePresence,
  motion,
  useMotionValueEvent,
  useReducedMotion,
  useScroll,
} from 'motion/react'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../../lib/cn.ts'
import { useMediaQuery } from '../../../lib/hooks/useMediaQuery.ts'
import { ProductShot } from './ProductShot.tsx'
import { SectionHeading } from './Section.tsx'

/** Where each overlay sits on its 1280×800 screenshot, in percent. */
const STEPS = [
  { key: 'plan', shot: '/landing/calendar.jpg', ring: [18.9, 57, 78.6, 10.5], cursor: [43, 59] },
  { key: 'create', shot: '/landing/composer.jpg', ring: [72.7, 26, 24.1, 12], cursor: [77.7, 70] },
  { key: 'publish', shot: '/landing/library.jpg', ring: [84.4, 23, 12.5, 68], cursor: [90, 40] },
  { key: 'reply', shot: '/landing/inbox.jpg', ring: [44.4, 47, 51.7, 8.5], cursor: [57, 58.5] },
] as const
type StepKey = (typeof STEPS)[number]['key']
const EASE = [0.22, 1, 0.36, 1] as const

/** The real screen for a step, with a highlight ring, a cursor gliding in and a toast. */
function AnnotatedShot({ step }: { step: (typeof STEPS)[number] }) {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const [left, top, width, height] = step.ring
  const [cx, cy] = step.cursor
  return (
    <div className="relative">
      <ProductShot
        src={step.shot}
        alt={t('public.landing.scene.shotAlt', {
          screen: t(`public.landing.scene.steps.${step.key}.screen`),
        })}
        label={t('public.landing.hero.sample')}
      />
      <motion.span
        aria-hidden
        initial={reduced ? false : { opacity: 0, scale: 1.08 }}
        animate={{ opacity: 1, scale: 1 }}
        transition={{ delay: 0.35, duration: 0.5, ease: EASE }}
        className="pointer-events-none absolute rounded-[6px] ring-2 ring-accent-anchor ring-offset-2 ring-offset-transparent"
        style={{ left: `${left}%`, top: `${top}%`, width: `${width}%`, height: `${height}%` }}
      >
        {!reduced && (
          <motion.span
            className="absolute inset-0 rounded-[6px] ring-2 ring-accent-anchor/60"
            animate={{ scale: [1, 1.04, 1], opacity: [0.8, 0, 0.8] }}
            transition={{ duration: 2, repeat: Infinity, ease: 'easeInOut' }}
          />
        )}
      </motion.span>
      {!reduced && (
        <motion.span
          aria-hidden
          initial={{ left: '96%', top: '96%', opacity: 0 }}
          animate={{ left: `${cx}%`, top: `${cy}%`, opacity: 1 }}
          transition={{ delay: 0.5, duration: 1.1, ease: EASE }}
          className="pointer-events-none absolute text-[#0b0f17] drop-shadow-md"
        >
          <MousePointer2 className="size-5 fill-white" />
        </motion.span>
      )}
      <motion.p
        aria-hidden
        initial={reduced ? false : { opacity: 0, y: 12, scale: 0.96 }}
        animate={{ opacity: 1, y: 0, scale: 1 }}
        transition={{ delay: 1.1, type: 'spring', stiffness: 300, damping: 22 }}
        className="absolute start-4 bottom-4 inline-flex items-center gap-1.5 rounded-full bg-[#0b0f17] px-3 py-1.5 text-[12px] font-medium text-white shadow-float"
      >
        <Sparkles className="size-3.5 text-amber-300" />
        {t(`public.landing.scene.toasts.${step.key}`)}
      </motion.p>
    </div>
  )
}

/**
 * How it works, told by scrolling (D-236). On wide screens the section pins: as you scroll, the
 * steps advance and the real screens change, each annotated. On phones, a plain list of steps.
 */
export function StorySection() {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const wide = useMediaQuery('(min-width: 1024px)')
  const ref = useRef<HTMLElement>(null)
  const [active, setActive] = useState<StepKey>('plan')
  const { scrollYProgress } = useScroll({ target: ref, offset: ['start start', 'end end'] })
  useMotionValueEvent(scrollYProgress, 'change', (p) => {
    const step = STEPS[Math.min(STEPS.length - 1, Math.max(0, Math.floor(p * STEPS.length)))]
    if (step && step.key !== active) setActive(step.key)
  })
  const k = (key: string) => t(`public.landing.scene.${key}` as never) as string
  const pinned = wide && !reduced
  const current = STEPS.find((s) => s.key === active) ?? STEPS[0]

  const steps = (
    <ol className="flex flex-col gap-2">
      {STEPS.map((step, i) => {
        const on = pinned ? step.key === active : true
        return (
          <li key={step.key} className="relative flex gap-4 ps-4">
            <span
              aria-hidden
              className="absolute start-0 top-1 bottom-1 w-0.5 overflow-hidden rounded-full bg-white/10"
            >
              <motion.span
                className="block w-full bg-accent-anchor"
                animate={{ height: on ? '100%' : '0%' }}
                transition={{ duration: 0.5, ease: EASE }}
              />
            </span>
            <span className="text-xs text-fg-subtle tabular">{String(i + 1).padStart(2, '0')}</span>
            <span>
              <span
                className={cn(
                  'block text-[17px] font-semibold transition-colors duration-300',
                  on ? 'text-fg' : 'text-fg-subtle',
                )}
              >
                {k(`steps.${step.key}.title`)}
              </span>
              <span
                className={cn(
                  'mt-1 block text-[14px] leading-relaxed transition-colors duration-300',
                  on ? 'text-fg-muted' : 'text-fg-subtle/70',
                )}
              >
                {k(`steps.${step.key}.body`)}
              </span>
            </span>
          </li>
        )
      })}
    </ol>
  )

  if (!pinned) {
    return (
      <section
        ref={ref}
        aria-labelledby="studio-scene-title"
        className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28"
      >
        <SectionHeading id="studio-scene-title" title={k('title')} lead={k('lead')} />
        <div className="mt-10 flex flex-col gap-12">
          {STEPS.map((step, i) => (
            <div key={step.key} className="flex flex-col gap-4">
              <p className="text-[17px] font-semibold text-fg">
                <span className="me-2 text-xs text-fg-subtle tabular">
                  {String(i + 1).padStart(2, '0')}
                </span>
                {k(`steps.${step.key}.title`)}
              </p>
              <p className="-mt-2 text-[14px] text-fg-muted">{k(`steps.${step.key}.body`)}</p>
              <AnnotatedShot step={step} />
            </div>
          ))}
        </div>
      </section>
    )
  }

  return (
    <section ref={ref} aria-labelledby="studio-scene-title" className="relative h-[420vh]">
      <div className="sticky top-0 flex h-dvh items-center">
        <div className="mx-auto grid w-full max-w-6xl items-center gap-12 px-8 lg:grid-cols-[22rem_minmax(0,1fr)]">
          <div>
            <SectionHeading id="studio-scene-title" title={k('title')} lead={k('lead')} />
            <div className="mt-10">{steps}</div>
          </div>
          <div className="relative [perspective:1400px]">
            <AnimatePresence mode="popLayout" initial={false}>
              <motion.div
                key={current.key}
                initial={{ opacity: 0, y: 60, rotateX: 10, scale: 0.96 }}
                animate={{ opacity: 1, y: 0, rotateX: 0, scale: 1 }}
                exit={{ opacity: 0, y: -60, rotateX: -8, scale: 0.96 }}
                transition={{ duration: 0.7, ease: EASE }}
              >
                <AnnotatedShot step={current} />
              </motion.div>
            </AnimatePresence>
          </div>
        </div>
      </div>
    </section>
  )
}
