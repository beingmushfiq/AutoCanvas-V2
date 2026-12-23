import { Check, Loader } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { cn } from '../../lib/cn.ts'
import { demoProblem, startDemo, type DemoProblem, type DemoStage } from './startDemo.ts'

const STAGES: DemoStage[] = ['check', 'build', 'open']

/**
 * The live demo launcher (D-235): opens, runs the bot check, builds the visitor's own workspace and
 * takes them into it, showing each step; if something stops it, says why and what to do instead.
 */
export function DemoLauncher({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const [attempt, setAttempt] = useState(0)
  return open ? (
    // A fresh run for each opening and each retry: no state carried over from the last one.
    <DemoRun key={attempt} onOpenChange={onOpenChange} onRetry={() => setAttempt((n) => n + 1)} />
  ) : null
}

function DemoRun({
  onOpenChange,
  onRetry,
}: {
  onOpenChange: (open: boolean) => void
  onRetry: () => void
}) {
  const { t, i18n } = useTranslation()
  const [stage, setStage] = useState<DemoStage>('check')
  const [problem, setProblem] = useState<DemoProblem | null>(null)
  const turnstileHost = useRef<HTMLDivElement>(null)
  const locale = useRef(i18n.language)

  useEffect(() => {
    let cancelled = false
    startDemo(locale.current, (next) => !cancelled && setStage(next), turnstileHost.current).catch(
      (error: unknown) => {
        if (!cancelled) setProblem(demoProblem(error))
      },
    )
    return () => {
      cancelled = true
    }
  }, [])

  const current = STAGES.indexOf(stage)

  return (
    <Dialog
      open
      onOpenChange={onOpenChange}
      title={problem ? t(`demo.launcher.problem.${problem}.title`) : t('demo.launcher.title')}
      description={problem ? t(`demo.launcher.problem.${problem}.body`) : t('demo.launcher.body')}
    >
      {problem ? (
        <div className="flex flex-wrap justify-end gap-2">
          {problem === 'failed' || problem === 'busy' ? (
            <Button size="sm" onClick={onRetry}>
              {t('demo.launcher.retry')}
            </Button>
          ) : null}
          <Button asChild size="sm" variant="primary">
            <Link to="/sign-up">{t('demo.launcher.createAccount')}</Link>
          </Button>
        </div>
      ) : (
        <ol className="flex flex-col gap-3" aria-live="polite">
          {STAGES.map((key, i) => (
            <li key={key} className="flex items-center gap-3 text-[14px]">
              <span
                aria-hidden
                className={cn(
                  'flex size-6 items-center justify-center rounded-full border',
                  i < current
                    ? 'border-success bg-success text-white dark:text-canvas'
                    : i === current
                      ? 'border-fg text-fg'
                      : 'border-border text-fg-subtle',
                )}
              >
                {i < current ? (
                  <Check className="size-3.5" strokeWidth={3} />
                ) : i === current ? (
                  <Loader className="size-3.5 animate-spin" />
                ) : (
                  <span className="text-[11px] tabular">{i + 1}</span>
                )}
              </span>
              <span className={i <= current ? 'text-fg' : 'text-fg-subtle'}>
                {t(`demo.launcher.stage.${key}`)}
              </span>
            </li>
          ))}
        </ol>
      )}
      <div ref={turnstileHost} className="mt-3 empty:hidden" />
    </Dialog>
  )
}
