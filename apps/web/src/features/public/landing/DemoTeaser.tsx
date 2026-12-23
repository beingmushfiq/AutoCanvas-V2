import { Check, Loader } from 'lucide-react'
import { AnimatePresence, motion, useInView, useReducedMotion } from 'motion/react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../../lib/cn.ts'
import { DemoButton } from './DemoButton.tsx'

const LOG = ['check', 'build', 'fill', 'open'] as const
const EASE = [0.22, 1, 0.36, 1] as const
/** Ticks: log lines (0–3), "ready" (4), then the four checklist ticks (5–8), then a pause. */
const LAST_TICK = 10

/**
 * The live demo teaser (D-236): a loop of what happens when you click (the build log, then the
 * sandbox's own checklist ticking off) beside one big button into the real thing.
 */
export function DemoTeaser({ onDemo }: { onDemo: () => void }) {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const ref = useRef<HTMLDivElement>(null)
  const inView = useInView(ref, { amount: 0.4 })
  const [tick, setTick] = useState(reduced ? LAST_TICK : 0)
  const k = (key: string) => t(`public.landing.teaser.${key}` as never) as string
  const tasks = t('public.landing.teaser.tasks', { returnObjects: true }) as string[]

  useEffect(() => {
    if (reduced || !inView) return
    const timer = window.setTimeout(
      () => setTick((n) => (n >= LAST_TICK ? 0 : n + 1)),
      tick === LAST_TICK ? 2200 : 650,
    )
    return () => window.clearTimeout(timer)
  }, [tick, inView, reduced])

  return (
    <section
      aria-labelledby="teaser-title"
      className="relative overflow-x-clip px-5 py-24 md:px-8 md:py-32"
    >
      {/* Motion graphics: warm light drifting behind the night. */}
      {!reduced && (
        <>
          <motion.span
            aria-hidden
            className="pointer-events-none absolute -top-20 left-[10%] size-[28rem] rounded-full bg-amber-500/15 blur-3xl"
            animate={{ x: [0, 60, 0], y: [0, 30, 0] }}
            transition={{ duration: 14, repeat: Infinity, ease: 'easeInOut' }}
          />
          <motion.span
            aria-hidden
            className="pointer-events-none absolute right-[5%] -bottom-24 size-[24rem] rounded-full bg-orange-600/10 blur-3xl"
            animate={{ x: [0, -50, 0], y: [0, -40, 0] }}
            transition={{ duration: 17, repeat: Infinity, ease: 'easeInOut' }}
          />
        </>
      )}

      <div className="relative mx-auto grid max-w-6xl items-center gap-14 lg:grid-cols-2">
        <div>
          <h2
            id="teaser-title"
            className="section-title text-[clamp(2.2rem,4.6vw,3.6rem)] leading-[1.04] font-semibold tracking-[-0.035em] text-balance text-fg"
          >
            {k('title')}
          </h2>
          <p className="mt-5 max-w-xl text-[clamp(1rem,1.3vw,1.12rem)] leading-relaxed text-fg-muted">
            {k('lead')}
          </p>
          <div className="mt-9">
            <DemoButton onClick={onDemo} label={k('cta')} tone="night" size="lg" />
          </div>
          <p className="mt-4 text-xs text-fg-subtle">{k('note')}</p>
        </div>

        <div ref={ref} aria-hidden className="relative">
          <div className="rounded-[16px] border border-white/10 bg-white/[0.04] p-6 shadow-float backdrop-blur-sm">
            <ol className="flex flex-col gap-3">
              {LOG.map((line, i) => {
                const done = tick > i
                const running = tick === i
                return (
                  <li key={line} className="flex items-center gap-3 text-[14px]">
                    <span
                      className={cn(
                        'flex size-6 items-center justify-center rounded-full border transition-colors duration-300',
                        done
                          ? 'border-success bg-success text-[#0b0f17]'
                          : running
                            ? 'border-fg text-fg'
                            : 'border-white/15 text-fg-subtle',
                      )}
                    >
                      {done ? (
                        <motion.span
                          initial={{ scale: 0 }}
                          animate={{ scale: 1 }}
                          transition={{ type: 'spring', stiffness: 500, damping: 18 }}
                        >
                          <Check className="size-3.5" strokeWidth={3} />
                        </motion.span>
                      ) : running ? (
                        <Loader className="size-3.5 animate-spin" />
                      ) : null}
                    </span>
                    <span className={done || running ? 'text-fg' : 'text-fg-subtle'}>
                      {k(`log.${line}`)}
                    </span>
                  </li>
                )
              })}
            </ol>

            <AnimatePresence>
              {tick >= 4 && (
                <motion.div
                  initial={{ opacity: 0, y: 16, scale: 0.97 }}
                  animate={{ opacity: 1, y: 0, scale: 1 }}
                  exit={{ opacity: 0 }}
                  transition={{ duration: 0.5, ease: EASE }}
                  className="mt-6 rounded-card border border-white/10 bg-[#0b0f17]/70 p-4"
                >
                  <div className="flex items-center justify-between">
                    <span className="text-[13px] font-semibold text-fg">{k('checklist')}</span>
                    <span className="rounded-full bg-success/15 px-2 py-0.5 text-[11px] font-semibold text-success">
                      {k('ready')}
                    </span>
                  </div>
                  <ul className="mt-3 flex flex-col gap-2">
                    {tasks.map((task, i) => {
                      const ticked = tick >= 5 + i
                      return (
                        <li key={task} className="flex items-center gap-2.5 text-[13px]">
                          <motion.span
                            animate={ticked ? { scale: [1, 1.35, 1] } : { scale: 1 }}
                            transition={{ duration: 0.35 }}
                            className={cn(
                              'flex size-4.5 items-center justify-center rounded-full border transition-colors',
                              ticked
                                ? 'border-success bg-success text-[#0b0f17]'
                                : 'border-white/20',
                            )}
                          >
                            {ticked && <Check className="size-3" strokeWidth={3} />}
                          </motion.span>
                          <span className={ticked ? 'text-fg-subtle line-through' : 'text-fg'}>
                            {task}
                          </span>
                        </li>
                      )
                    })}
                  </ul>
                </motion.div>
              )}
            </AnimatePresence>
          </div>
        </div>
      </div>
    </section>
  )
}
