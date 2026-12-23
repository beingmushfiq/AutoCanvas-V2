import { Check, ChevronDown, PartyPopper } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { cn } from '../../lib/cn.ts'
import { readStored, writeStored } from '../../lib/storage.ts'
import { useSignOut } from '../auth/session.ts'
import { DEMO_TASKS, useDemoProgress } from './demoApi.ts'

/**
 * "Try these" (D-235): four things that show what AutoCanvas does, ticked off from what the visitor
 * actually did. After the first one, a single friendly invitation to keep their work for real.
 */
export function DemoChecklist({ workspaceId }: { workspaceId: string }) {
  const { t } = useTranslation()
  const progress = useDemoProgress(workspaceId, true)
  const [open, setOpen] = useState(
    () => readStored(`autocanvas.demoChecklist.${workspaceId}`) !== 'closed',
  )
  const [nudge, setNudge] = useState(false)
  const signOut = useSignOut()
  const navigate = useNavigate()
  const doneKeys = new Set(progress.data?.tasks.filter((task) => task.done).map((task) => task.key))
  const done = doneKeys.size
  const previous = useRef<number | null>(null)

  useEffect(() => {
    if (progress.data === undefined) return
    const nudgeKey = `autocanvas.demoNudged.${workspaceId}`
    if (previous.current !== null && done > previous.current && readStored(nudgeKey) !== 'yes') {
      writeStored(nudgeKey, 'yes')
      setNudge(true)
    }
    previous.current = done
  }, [done, progress.data, workspaceId])

  const toggle = () => {
    writeStored(`autocanvas.demoChecklist.${workspaceId}`, open ? 'closed' : 'open')
    setOpen(!open)
  }
  const keepGoing = async () => {
    await signOut().catch(() => undefined)
    await navigate('/sign-up')
  }

  return (
    <>
      <section
        data-tour="checklist"
        aria-labelledby="demo-checklist-title"
        className="fixed end-4 bottom-20 z-30 w-[min(20rem,calc(100vw-2rem))] rounded-card border border-border bg-surface shadow-float md:bottom-4"
      >
        <button
          type="button"
          onClick={toggle}
          aria-expanded={open}
          className="flex w-full items-center gap-3 px-4 py-3 text-start"
        >
          <span className="min-w-0 flex-1">
            <span id="demo-checklist-title" className="block text-[13px] font-semibold text-fg">
              {t('demo.checklist.title')}
            </span>
            <span className="mt-1.5 block h-1 overflow-hidden rounded-full bg-surface-muted">
              <span
                className="block h-full rounded-full bg-accent-anchor transition-[width] duration-500"
                style={{ width: `${(done / DEMO_TASKS.length) * 100}%` }}
              />
            </span>
          </span>
          <span className="text-xs text-fg-subtle tabular">
            {t('demo.checklist.count', { done, total: DEMO_TASKS.length })}
          </span>
          <ChevronDown
            aria-hidden
            className={cn('size-4 text-fg-subtle transition-transform', !open && '-rotate-90')}
          />
        </button>
        {open && (
          <ol className="flex flex-col border-t border-border px-2 py-2">
            {DEMO_TASKS.map((task) => {
              const isDone = doneKeys.has(task.key)
              return (
                <li key={task.key}>
                  <Link
                    to={task.to}
                    className="flex items-start gap-3 rounded-control px-2 py-2 hover:bg-surface-muted"
                  >
                    <span
                      aria-hidden
                      className={cn(
                        'mt-0.5 flex size-4.5 shrink-0 items-center justify-center rounded-full border',
                        isDone
                          ? 'border-success bg-success text-white dark:text-canvas'
                          : 'border-border-strong',
                      )}
                    >
                      {isDone && <Check className="size-3" strokeWidth={3} />}
                    </span>
                    <span className="min-w-0">
                      <span
                        className={cn(
                          'block text-[13px] font-medium',
                          isDone ? 'text-fg-subtle line-through' : 'text-fg',
                        )}
                      >
                        {t(`demo.checklist.tasks.${task.key}.title`)}
                        <span className="sr-only">
                          {' '}
                          · {isDone ? t('demo.checklist.done') : t('demo.checklist.todo')}
                        </span>
                      </span>
                      {!isDone && (
                        <span className="block text-xs leading-5 text-fg-muted">
                          {t(`demo.checklist.tasks.${task.key}.hint`)}
                        </span>
                      )}
                    </span>
                  </Link>
                </li>
              )
            })}
          </ol>
        )}
      </section>

      <Dialog
        open={nudge}
        onOpenChange={setNudge}
        title={t(done >= DEMO_TASKS.length ? 'demo.nudge.allTitle' : 'demo.nudge.title')}
        description={t('demo.nudge.body')}
        footer={
          <>
            <Button size="sm" variant="ghost" onClick={() => setNudge(false)}>
              {t('demo.nudge.later')}
            </Button>
            <Button
              size="sm"
              variant="primary"
              icon={<PartyPopper aria-hidden className="size-4" />}
              onClick={() => void keepGoing()}
            >
              {t('demo.nudge.cta')}
            </Button>
          </>
        }
      />
    </>
  )
}
