import {
  CalendarDays,
  Check,
  Heart,
  House,
  Inbox,
  MousePointer2,
  Pause,
  PenSquare,
  Play,
  Sparkles,
  ThumbsUp,
} from 'lucide-react'
import { AnimatePresence, motion, useInView, useReducedMotion } from 'motion/react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../../lib/cn.ts'

const PHASES = ['idea', 'draft', 'approve', 'schedule', 'publish', 'reply'] as const
type Phase = (typeof PHASES)[number]
/** How long each phase plays, in milliseconds. */
const DURATION: Record<Phase, number> = {
  idea: 2600,
  draft: 3200,
  approve: 2400,
  schedule: 2600,
  publish: 2400,
  reply: 3400,
}
const EASE = [0.22, 1, 0.36, 1] as const
/** Which other sample post sits on each weekday column (Mon, Tue, Fri). */
const OTHER_DAYS: Record<number, number> = { 0: 0, 1: 1, 4: 2 }
const spring = { type: 'spring', stiffness: 320, damping: 26 } as const

/** Types a string out, a few characters at a time, while mounted. */
function Typed({ text, speed = 38 }: { text: string; speed?: number }) {
  const [count, setCount] = useState(0)
  useEffect(() => {
    const timer = window.setInterval(() => setCount((n) => (n >= text.length ? n : n + 2)), speed)
    return () => window.clearInterval(timer)
  }, [text, speed])
  return (
    <>
      {text.slice(0, count)}
      {count < text.length && (
        <span className="ms-px inline-block h-[1.05em] w-[2px] translate-y-[2px] animate-pulse bg-fg" />
      )}
    </>
  )
}

/**
 * The hero's product story (D-236): a code-built AutoCanvas window that takes one fictional post
 * from idea to AI draft, approval, the calendar and publishing, then brings a customer's reply back.
 * Plays only while on screen; pausable; a still frame for reduced motion. Sample data throughout.
 */
export function HeroStory() {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const ref = useRef<HTMLDivElement>(null)
  const inView = useInView(ref, { amount: 0.35 })
  const [phase, setPhase] = useState<Phase>(reduced ? 'schedule' : 'idea')
  const [paused, setPaused] = useState(false)
  const playing = !reduced && !paused && inView
  const k = (key: string) => t(`public.landing.story.${key}` as never) as string
  const at = PHASES.indexOf(phase)
  const others = t('public.landing.story.others', { returnObjects: true }) as [string, string][]

  useEffect(() => {
    if (!playing) return
    const timer = window.setTimeout(
      () => setPhase(PHASES[(at + 1) % PHASES.length] ?? 'idea'),
      DURATION[phase],
    )
    return () => window.clearTimeout(timer)
  }, [playing, phase, at])

  const reached = (p: Phase) => at >= PHASES.indexOf(p)

  return (
    <div ref={ref} className="relative">
      <div
        role="img"
        aria-label={k('label')}
        className="relative overflow-hidden rounded-[14px] border border-border bg-surface shadow-float"
      >
        {/* Window chrome */}
        <div
          aria-hidden
          className="flex h-9 items-center gap-2 border-b border-border bg-canvas px-3"
        >
          <span className="size-2.5 rounded-full bg-border-strong" />
          <span className="size-2.5 rounded-full bg-border-strong" />
          <span className="size-2.5 rounded-full bg-border-strong" />
          <span className="ms-3 rounded-[4px] border border-border bg-surface px-2 py-0.5 text-[10px] text-fg-subtle">
            app.autocanvas · Dhaka Roasters
          </span>
        </div>

        <div
          aria-hidden
          className="grid h-[22rem] grid-cols-[3.25rem_minmax(0,1fr)] sm:h-[26rem] sm:grid-cols-[9rem_minmax(0,1fr)]"
        >
          {/* Sidebar */}
          <nav className="flex flex-col gap-1 border-e border-border bg-canvas p-2">
            {(
              [
                ['home', House, false],
                ['create', PenSquare, at <= 2],
                ['calendar', CalendarDays, at === 3 || at === 4],
                ['inbox', Inbox, at === 5],
              ] as const
            ).map(([key, Icon, active]) => (
              <span
                key={key}
                className={cn(
                  'relative flex h-8 items-center gap-2 rounded-control px-2 text-[12px] transition-colors duration-300',
                  active ? 'bg-surface text-fg ring-1 ring-border' : 'text-fg-muted',
                )}
              >
                {active && (
                  <motion.span
                    layoutId="story-nav-bar"
                    transition={spring}
                    className="absolute start-0 top-1.5 bottom-1.5 w-0.5 rounded-full bg-accent-anchor"
                  />
                )}
                <Icon className="size-3.5 shrink-0" />
                <span className="hidden truncate sm:inline">{k(`nav.${key}`)}</span>
                {key === 'inbox' && reached('reply') && (
                  <motion.span
                    initial={{ scale: 0 }}
                    animate={{ scale: 1 }}
                    transition={spring}
                    className="ms-auto hidden size-4 items-center justify-center rounded-full bg-accent-anchor text-[9px] font-semibold text-white sm:flex"
                  >
                    1
                  </motion.span>
                )}
              </span>
            ))}
          </nav>

          {/* Stage */}
          <div className="relative overflow-hidden p-4 sm:p-6">
            <AnimatePresence mode="popLayout" initial={false}>
              {at <= 2 ? (
                <motion.div
                  key="compose"
                  initial={{ opacity: 0, y: 12 }}
                  animate={{ opacity: 1, y: 0 }}
                  exit={{ opacity: 0, y: -12 }}
                  transition={{ duration: 0.45, ease: EASE }}
                  className="flex flex-col gap-3"
                >
                  <div className="rounded-control border border-border-strong bg-surface px-3 py-2">
                    <p className="text-[10px] text-fg-subtle">{k('briefLabel')}</p>
                    <p className="mt-0.5 min-h-5 text-[13px] text-fg">
                      {phase === 'idea' && !reduced ? <Typed text={k('brief')} /> : k('brief')}
                    </p>
                  </div>
                  {reached('draft') && (
                    <motion.div
                      layoutId="story-post"
                      initial={{ opacity: 0, scale: 0.97 }}
                      animate={{ opacity: 1, scale: 1 }}
                      transition={{ duration: 0.4, ease: EASE }}
                      className="relative rounded-control border border-border bg-canvas p-3"
                    >
                      <p className="flex items-center gap-1.5 text-[10px] font-medium text-fg-muted">
                        <Sparkles className="size-3 text-accent" />
                        {k('draftBadge')}
                      </p>
                      <p className="mt-1.5 text-[13px] leading-5 text-fg">
                        {phase === 'draft' && !reduced ? (
                          <Typed text={k('draft')} speed={30} />
                        ) : (
                          k('draft')
                        )}
                      </p>
                      <div className="mt-3 flex items-center gap-2">
                        <motion.span
                          animate={phase === 'approve' ? { scale: [1, 0.94, 1] } : { scale: 1 }}
                          transition={{ delay: 1.1, duration: 0.3 }}
                          className={cn(
                            'rounded-control px-2.5 py-1 text-[11px] font-semibold transition-colors duration-300',
                            phase === 'approve'
                              ? 'bg-ink-btn text-ink-btn-fg'
                              : 'border border-border text-fg-muted',
                          )}
                        >
                          {k('approve')}
                        </motion.span>
                        <AnimatePresence>
                          {phase === 'approve' && (
                            <motion.span
                              initial={{ opacity: 0, scale: 1.6, rotate: -12 }}
                              animate={{ opacity: 1, scale: 1, rotate: -4 }}
                              transition={{ delay: 1.3, ...spring }}
                              className="inline-flex items-center gap-1 rounded-full border-2 border-success px-2 py-0.5 text-[10px] font-bold text-success uppercase"
                            >
                              <Check className="size-3" strokeWidth={3} />
                              {k('approved')}
                            </motion.span>
                          )}
                        </AnimatePresence>
                      </div>
                      {/* The cursor that clicks Approve */}
                      <AnimatePresence>
                        {phase === 'approve' && !reduced && (
                          <motion.span
                            initial={{ x: 220, y: 70, opacity: 0 }}
                            animate={{ x: 34, y: 86, opacity: 1 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: 0.9, ease: EASE }}
                            className="absolute start-0 top-0 text-fg drop-shadow"
                          >
                            <MousePointer2 className="size-5 fill-surface" />
                          </motion.span>
                        )}
                      </AnimatePresence>
                    </motion.div>
                  )}
                </motion.div>
              ) : at <= 4 ? (
                <motion.div
                  key="calendar"
                  initial={{ opacity: 0, y: 12 }}
                  animate={{ opacity: 1, y: 0 }}
                  exit={{ opacity: 0, y: -12 }}
                  transition={{ duration: 0.45, ease: EASE }}
                >
                  <p className="mb-2 text-[12px] font-semibold text-fg">{k('week')}</p>
                  <div className="grid grid-cols-5 gap-1.5">
                    {(t('public.landing.story.days', { returnObjects: true }) as string[]).map(
                      (day, i) => (
                        <div
                          key={day}
                          className="flex min-h-[13rem] flex-col gap-1.5 rounded-control border border-border bg-canvas p-1.5 sm:min-h-[16rem]"
                        >
                          <span className="text-[10px] text-fg-subtle">{day}</span>
                          {OTHER_DAYS[i] !== undefined && others[OTHER_DAYS[i]] && (
                            <span className="rounded-[5px] border border-border bg-surface p-1.5">
                              <span className="block text-[9px] text-fg-subtle tabular">
                                {others[OTHER_DAYS[i]]![0]}
                              </span>
                              <span className="line-clamp-2 text-[10px] leading-3.5 text-fg-muted">
                                {others[OTHER_DAYS[i]]![1]}
                              </span>
                            </span>
                          )}
                          {i === 3 && (
                            <motion.div
                              layoutId="story-post"
                              transition={spring}
                              className="relative rounded-[5px] border border-border bg-surface p-1.5"
                            >
                              <p className="text-[9px] text-fg-subtle tabular">{k('slot')}</p>
                              <p className="line-clamp-2 text-[10px] leading-3.5 text-fg">
                                {k('draft')}
                              </p>
                              <motion.span
                                key={phase}
                                initial={{ scale: 0.6, opacity: 0 }}
                                animate={{ scale: 1, opacity: 1 }}
                                transition={spring}
                                className={cn(
                                  'mt-1 inline-flex items-center gap-0.5 rounded-full px-1.5 py-px text-[9px] font-semibold',
                                  phase === 'publish'
                                    ? 'bg-success/15 text-success'
                                    : 'bg-surface-muted text-fg-muted',
                                )}
                              >
                                {phase === 'publish' && (
                                  <Check className="size-2.5" strokeWidth={3} />
                                )}
                                {phase === 'publish' ? k('published') : k('scheduled')}
                              </motion.span>
                              {/* Playful: reactions float up once it's live */}
                              {phase === 'publish' &&
                                !reduced &&
                                [Heart, ThumbsUp, Heart].map((Icon, n) => (
                                  <motion.span
                                    key={n}
                                    initial={{ y: 0, opacity: 0, scale: 0.6 }}
                                    animate={{ y: -60 - n * 18, opacity: [0, 1, 0], scale: 1 }}
                                    transition={{
                                      duration: 1.6,
                                      delay: 0.3 + n * 0.25,
                                      ease: 'easeOut',
                                    }}
                                    className="absolute end-1 top-0 text-accent"
                                    style={{ insetInlineEnd: 4 + n * 10 }}
                                  >
                                    <Icon className="size-3.5 fill-current" />
                                  </motion.span>
                                ))}
                            </motion.div>
                          )}
                        </div>
                      ),
                    )}
                  </div>
                </motion.div>
              ) : (
                <motion.div
                  key="inbox"
                  initial={{ opacity: 0, y: 12 }}
                  animate={{ opacity: 1, y: 0 }}
                  exit={{ opacity: 0, y: -12 }}
                  transition={{ duration: 0.45, ease: EASE }}
                  className="flex flex-col gap-3"
                >
                  <motion.div
                    initial={{ x: 40, opacity: 0 }}
                    animate={{ x: 0, opacity: 1 }}
                    transition={{ delay: 0.15, ...spring }}
                    className="self-start rounded-card rounded-ss-sm border border-border bg-canvas px-3 py-2"
                  >
                    <p className="text-[10px] text-fg-subtle">{k('replyFrom')}</p>
                    <p className="text-[13px] text-fg">{k('replyText')}</p>
                  </motion.div>
                  <motion.div
                    initial={{ y: 10, opacity: 0 }}
                    animate={{ y: 0, opacity: 1 }}
                    transition={{ delay: 1, duration: 0.4, ease: EASE }}
                    className="flex flex-wrap items-center gap-2 self-end rounded-card border border-accent/30 bg-accent-soft px-3 py-2"
                  >
                    <Sparkles className="size-3.5 text-accent" />
                    <span className="text-[12px] text-fg">{k('suggest')}</span>
                    <span className="rounded-control bg-ink-btn px-2 py-0.5 text-[11px] font-semibold text-ink-btn-fg">
                      {k('send')}
                    </span>
                  </motion.div>
                </motion.div>
              )}
            </AnimatePresence>
          </div>
        </div>
      </div>

      {/* Phase pills: progress, and a way to jump to any step */}
      <div className="mt-5 flex flex-wrap items-center justify-center gap-1.5">
        {PHASES.map((p, i) => (
          <button
            key={p}
            type="button"
            onClick={() => setPhase(p)}
            aria-current={p === phase ? 'step' : undefined}
            className={cn(
              'relative overflow-hidden rounded-full border px-3 py-1 text-[12px] font-medium transition-colors',
              p === phase
                ? 'border-fg text-fg'
                : i < at
                  ? 'border-border text-fg-muted'
                  : 'border-border text-fg-subtle hover:text-fg',
            )}
          >
            {p === phase && playing && (
              <motion.span
                key={`${p}-progress`}
                aria-hidden
                initial={{ scaleX: 0 }}
                animate={{ scaleX: 1 }}
                transition={{ duration: DURATION[p] / 1000, ease: 'linear' }}
                className="absolute inset-0 origin-left bg-surface-muted rtl:origin-right"
              />
            )}
            <span className="relative">{k(`phases.${p}`)}</span>
          </button>
        ))}
        {!reduced && (
          <button
            type="button"
            onClick={() => setPaused((v) => !v)}
            aria-label={paused ? k('play') : k('pause')}
            className="ms-1 inline-flex size-7 items-center justify-center rounded-full border border-border text-fg-muted hover:text-fg"
          >
            {paused ? <Play className="size-3.5" /> : <Pause className="size-3.5" />}
          </button>
        )}
      </div>
    </div>
  )
}
