import { CircleCheck, CircleSlash, Clock, Hand } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import type { RunDetail, Step } from './automationApi.ts'

const outcomeTone = {
  allow: 'success',
  approve: 'warning',
  defer: 'info',
  block: 'danger',
} as const
const statusTone: Record<string, 'success' | 'warning' | 'danger' | 'info' | 'pending'> = {
  completed: 'success',
  waiting: 'warning',
  waiting_approval: 'warning',
  blocked: 'danger',
  failed: 'danger',
  cancelled: 'info',
  skipped: 'info',
  queued: 'pending',
  running: 'pending',
  pending: 'pending',
}

export function RunStatus({ status }: { status: string }) {
  const { t } = useTranslation()
  return (
    <StatusBadge tone={statusTone[status] ?? 'info'}>
      {t(`automation.status.${status}`, { defaultValue: status })}
    </StatusBadge>
  )
}

/** One run: what triggered it and, for every step, the policy decision with each check (E11-06). */
export function RunView({ run }: { run: RunDetail }) {
  const { t, i18n } = useTranslation()
  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm">
          <span className="font-medium">{run.workflow.name}</span>
          <span className="text-fg-muted">
            {' '}
            · {t('automation.version', { version: run.version })} ·{' '}
            {new Date(run.created_at).toLocaleString(i18n.language, {
              dateStyle: 'medium',
              timeStyle: 'short',
            })}
          </span>
        </p>
        {run.dry_run ? (
          <StatusBadge tone="info">{t('automation.dryRunBadge')}</StatusBadge>
        ) : (
          <RunStatus status={run.status} />
        )}
      </div>
      {run.summary && <p className="text-sm text-fg-muted">{run.summary}</p>}
      {Object.keys(run.event).length > 0 && (
        <div className="rounded-control bg-surface-muted p-3 text-sm">
          <p className="mb-1 text-xs font-medium text-fg-muted">
            {t('automation.triggeredBy', {
              trigger: t(`automation.trigger.${run.trigger}`, { defaultValue: run.trigger }),
            })}
          </p>
          {run.event.title && <p className="font-medium">{run.event.title}</p>}
          {run.event.text && <p className="whitespace-pre-wrap">{run.event.text}</p>}
        </div>
      )}
      <ol className="flex flex-col gap-3">
        {run.steps.map((s) => (
          <StepView key={s.id} step={s} dryRun={run.dry_run} />
        ))}
      </ol>
    </div>
  )
}

function StepView({ step, dryRun }: { step: Step; dryRun: boolean }) {
  const { t } = useTranslation()
  const d = step.decision
  return (
    <li className="flex flex-col gap-2 rounded-card border border-border p-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="text-sm font-medium">
          {step.position + 1}. {step.label}
          {step.external && (
            <span className="ms-2 rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">
              {t('automation.outside')}
            </span>
          )}
        </span>
        {dryRun && d ? (
          <StatusBadge tone={outcomeTone[d.outcome]}>
            {t(`automation.outcome.${d.outcome}`)}
          </StatusBadge>
        ) : (
          <RunStatus status={step.status} />
        )}
      </div>
      {step.error && <p className="text-sm text-danger">{step.error}</p>}
      {step.approved_by && (
        <p className="text-xs text-fg-muted">
          {t('automation.decidedBy', { name: step.approved_by })}
        </p>
      )}
      {step.credits > 0 && (
        <p className="text-xs text-fg-muted">{t('automation.credits', { count: step.credits })}</p>
      )}
      {d && (
        <details className="text-xs">
          <summary className="cursor-pointer text-fg-muted hover:text-fg">
            {t('automation.checks', { count: d.checks.length })}
          </summary>
          <ul className="mt-2 flex flex-col gap-1">
            {d.checks.map((c) => (
              <li key={c.key} className="flex items-start gap-1.5">
                {c.ok ? (
                  <CircleCheck aria-hidden className="mt-0.5 size-3.5 shrink-0 text-success" />
                ) : c.key === 'quiet_hours' || c.key === 'cooldown' ? (
                  <Clock aria-hidden className="mt-0.5 size-3.5 shrink-0 text-info" />
                ) : c.key === 'autonomy' || c.key === 'content_checks' ? (
                  <Hand aria-hidden className="mt-0.5 size-3.5 shrink-0 text-warning" />
                ) : (
                  <CircleSlash aria-hidden className="mt-0.5 size-3.5 shrink-0 text-danger" />
                )}
                <span>
                  <span className="sr-only">
                    {c.ok ? t('automation.passed') : t('automation.notPassed')}:{' '}
                  </span>
                  {c.detail}
                </span>
              </li>
            ))}
          </ul>
        </details>
      )}
    </li>
  )
}
