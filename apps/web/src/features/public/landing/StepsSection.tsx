import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../../lib/cn.ts'
import { ProductShot } from './ProductShot.tsx'
import { SectionHeading } from './Section.tsx'

const STEPS = [
  { key: 'plan', shot: '/landing/calendar.jpg' },
  { key: 'create', shot: '/landing/composer.jpg' },
  { key: 'publish', shot: '/landing/library.jpg' },
  { key: 'reply', shot: '/landing/inbox.jpg' },
] as const

/** How it works: four steps on the left, the real screen for the chosen step on the right. */
export function StepsSection() {
  const { t } = useTranslation()
  const [active, setActive] = useState<(typeof STEPS)[number]['key']>('plan')
  const current = STEPS.find((step) => step.key === active) ?? STEPS[0]
  const k = (key: string) => t(`public.landing.scene.${key}` as never) as string

  return (
    <section
      aria-labelledby="studio-scene-title"
      className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28"
    >
      <SectionHeading id="studio-scene-title" title={k('title')} lead={k('lead')} />
      <div className="mt-12 grid items-start gap-8 lg:grid-cols-[20rem_minmax(0,1fr)] lg:gap-12">
        <ol
          role="tablist"
          aria-orientation="vertical"
          aria-label={k('title')}
          className="flex flex-col gap-1"
        >
          {STEPS.map((step, i) => {
            const selected = step.key === active
            return (
              <li key={step.key} role="presentation">
                <button
                  type="button"
                  role="tab"
                  id={`step-${step.key}`}
                  aria-selected={selected}
                  aria-controls="step-panel"
                  tabIndex={selected ? 0 : -1}
                  onClick={() => setActive(step.key)}
                  onKeyDown={(event) => {
                    if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return
                    event.preventDefault()
                    const next =
                      STEPS[
                        (i + (event.key === 'ArrowDown' ? 1 : -1) + STEPS.length) % STEPS.length
                      ]
                    if (!next) return
                    setActive(next.key)
                    document.getElementById(`step-${next.key}`)?.focus()
                  }}
                  className={cn(
                    'relative flex w-full gap-4 rounded-control px-4 py-3.5 text-start transition-colors',
                    selected ? 'bg-surface ring-1 ring-border' : 'hover:bg-surface-muted',
                  )}
                >
                  {selected && (
                    <span
                      aria-hidden
                      className="absolute start-0 top-3 bottom-3 w-0.5 rounded-full bg-accent-anchor"
                    />
                  )}
                  <span className="mt-0.5 text-xs text-fg-subtle tabular">
                    {String(i + 1).padStart(2, '0')}
                  </span>
                  <span>
                    <span className="block text-[15px] font-semibold text-fg">
                      {k(`steps.${step.key}.title`)}
                    </span>
                    <span
                      className={cn(
                        'mt-1 block text-[13px] leading-5 text-fg-muted',
                        !selected && 'hidden lg:block',
                      )}
                    >
                      {k(`steps.${step.key}.body`)}
                    </span>
                  </span>
                </button>
              </li>
            )
          })}
        </ol>
        <div id="step-panel" role="tabpanel" aria-labelledby={`step-${current.key}`}>
          <ProductShot
            key={current.key}
            src={current.shot}
            alt={t('public.landing.scene.shotAlt', { screen: k(`steps.${current.key}.screen`) })}
            label={t('public.landing.hero.sample')}
          />
        </div>
      </div>
    </section>
  )
}
