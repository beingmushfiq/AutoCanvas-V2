import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { readStored, writeStored } from '../../lib/storage.ts'

const STEPS = ['checklist', 'calendar', 'create', 'inbox'] as const
type Step = (typeof STEPS)[number]

const target = (step: Step) => {
  const el = document.querySelector<HTMLElement>(`[data-tour="${step}"]`)
  if (!el) return null
  const rect = el.getBoundingClientRect()
  return rect.width > 0 && rect.height > 0 ? rect : null
}

/**
 * A short welcome tour for a new demo visitor (D-235): a spotlight on four places, each with one
 * sentence. Skippable, keyboard-friendly, shown once per sandbox.
 */
export function DemoTour({ workspaceId }: { workspaceId: string }) {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const storageKey = `autocanvas.demoTour.${workspaceId}`
  const [active, setActive] = useState(() => readStored(storageKey) !== 'done')
  const [index, setIndex] = useState(0)
  const [rect, setRect] = useState<DOMRect | null>(null)
  const [steps, setSteps] = useState<Step[]>([])
  const card = useRef<HTMLDivElement>(null)
  const step = steps[index]

  // Once the shell has rendered, keep only steps whose target is on screen (the sidebar isn't, on
  // phones). The checklist mounts a moment later, so look again shortly after.
  useEffect(() => {
    if (!active) return
    const find = () => setSteps(STEPS.filter((candidate) => target(candidate) !== null))
    find()
    const timer = window.setTimeout(find, 400)
    return () => window.clearTimeout(timer)
  }, [active])

  const finish = () => {
    writeStored(storageKey, 'done')
    setActive(false)
    if (params.has('demo')) {
      const next = new URLSearchParams(params)
      next.delete('demo')
      setParams(next, { replace: true })
    }
  }

  useLayoutEffect(() => {
    if (!active || !step) return
    const measure = () => setRect(target(step))
    measure()
    window.addEventListener('resize', measure)
    return () => window.removeEventListener('resize', measure)
  }, [active, step])

  useEffect(() => {
    if (active && step) card.current?.focus()
  }, [active, step])

  // Keys work wherever focus is while the tour is open: Esc skips, arrows and Enter step.
  useEffect(() => {
    if (!active || !step) return
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') finish()
      else if (event.key === 'ArrowRight' || event.key === 'Enter') {
        if (index === steps.length - 1) finish()
        else setIndex(index + 1)
      } else if (event.key === 'ArrowLeft' && index > 0) setIndex(index - 1)
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  })

  if (!active || !step || !rect) return null

  const pad = 6
  const cardWidth = 300
  const below = rect.bottom + 12 + 160 < window.innerHeight
  const left = Math.min(Math.max(12, rect.left), window.innerWidth - cardWidth - 12)
  const last = index === steps.length - 1

  return (
    <div className="fixed inset-0 z-50" role="presentation">
      <div
        aria-hidden
        className="pointer-events-none absolute rounded-control transition-all duration-300 ease-out"
        style={{
          top: rect.top - pad,
          left: rect.left - pad,
          width: rect.width + pad * 2,
          height: rect.height + pad * 2,
          boxShadow: '0 0 0 9999px rgb(11 15 23 / 0.55)',
        }}
      />
      <div
        ref={card}
        role="dialog"
        aria-modal="true"
        aria-labelledby="demo-tour-title"
        tabIndex={-1}
        className="absolute rounded-card border border-border bg-surface p-4 shadow-float outline-none"
        style={{
          width: cardWidth,
          left,
          ...(below ? { top: rect.bottom + 12 } : { top: Math.max(12, rect.top - 12 - 150) }),
        }}
      >
        <p className="text-xs text-fg-subtle tabular">
          {t('demo.tour.step', { current: index + 1, total: steps.length })}
        </p>
        <h2 id="demo-tour-title" className="mt-1 text-[15px] font-semibold text-fg">
          {t(`demo.tour.steps.${step}.title`)}
        </h2>
        <p className="mt-1 text-[13px] leading-5 text-fg-muted">
          {t(`demo.tour.steps.${step}.body`)}
        </p>
        <div className="mt-4 flex items-center justify-between gap-2">
          <Button size="sm" variant="ghost" onClick={finish}>
            {t('demo.tour.skip')}
          </Button>
          <Button
            size="sm"
            variant="primary"
            onClick={() => (last ? finish() : setIndex(index + 1))}
          >
            {last ? t('demo.tour.done') : t('demo.tour.next')}
          </Button>
        </div>
      </div>
    </div>
  )
}
