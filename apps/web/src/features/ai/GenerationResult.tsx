import { CircleAlert, Copy, PenSquare } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import type { AiGeneration } from './aiApi.ts'

const tone = {
  queued: 'pending',
  running: 'pending',
  completed: 'success',
  failed: 'danger',
} as const

/** One generation: outputs with their checks, and how it was made and paid for. */
export function GenerationResult({ generation }: { generation: AiGeneration }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { notify } = useToast()
  const g = generation

  return (
    <section aria-labelledby={`gen-${g.id}`} className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 id={`gen-${g.id}`} className="text-lg font-semibold">
          {t(`ai.task.${g.task_type}`)} · {g.brand.name}
        </h2>
        <StatusBadge tone={tone[g.status]}>{t(`ai.status.${g.status}`)}</StatusBadge>
      </div>
      <p className="text-sm text-fg-muted">“{g.instructions}”</p>

      <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-control bg-surface-muted p-3 text-xs">
        <dt className="text-fg-muted">{t('ai.meta.model')}</dt>
        <dd>
          {g.provider_name} · {g.model}
          {g.is_simulated && (
            <span className="ms-2 rounded-full bg-warning/15 px-2 py-0.5 font-medium text-warning">
              {t('feed.simulated')}
            </span>
          )}
        </dd>
        <dt className="text-fg-muted">{t('ai.meta.grounding')}</dt>
        <dd>
          {t('ai.meta.profileVersion', { version: g.brand.profile_version ?? '—' })}
          {g.sources.length > 0 && ` · ${t('ai.meta.sources', { count: g.sources.length })}`}
        </dd>
        <dt className="text-fg-muted">{t('ai.meta.billing')}</dt>
        <dd>
          {g.billing_route === 'byok'
            ? t('ai.meta.byok')
            : g.status === 'completed'
              ? t('ai.meta.charged', { count: g.charged_credits })
              : t('ai.meta.reserved', { count: g.reserved_credits })}
        </dd>
      </dl>

      {g.error && <p className="text-sm text-danger">{g.error.message}</p>}

      <ol className="flex flex-col gap-3">
        {g.outputs.map((o, i) => (
          <li
            key={o.id}
            className="flex flex-col gap-2 rounded-card border border-border bg-surface p-4"
          >
            <div className="flex items-center justify-between gap-2">
              <span className="text-xs font-medium text-fg-muted">
                {t('ai.option', { number: i + 1 })}
              </span>
              <StatusBadge
                tone={
                  o.moderation_status === 'blocked'
                    ? 'danger'
                    : o.moderation_status === 'warning'
                      ? 'warning'
                      : 'success'
                }
              >
                {t(`ai.moderation.${o.moderation_status}`)}
              </StatusBadge>
            </div>
            <p className="text-sm whitespace-pre-wrap">{o.text}</p>
            {o.issues.length > 0 && (
              <ul className="flex flex-col gap-1">
                {o.issues.map((issue) => (
                  <li
                    key={issue.code + issue.message}
                    className={`flex items-start gap-1.5 text-xs ${issue.severity === 'block' ? 'font-medium text-danger' : 'text-warning'}`}
                  >
                    <CircleAlert aria-hidden className="mt-0.5 size-3.5 shrink-0" />
                    {issue.message}
                  </li>
                ))}
              </ul>
            )}
            <div className="flex flex-wrap gap-2">
              <Button
                size="sm"
                variant="primary"
                icon={<PenSquare aria-hidden className="size-4" />}
                onClick={() =>
                  void navigate('/content/new', {
                    state: {
                      aiDraft: {
                        text: o.text,
                        brandId: g.brand.id,
                        title: t('ai.draftTitle', { instructions: g.instructions.slice(0, 80) }),
                      },
                    },
                  })
                }
              >
                {t('ai.useInPost')}
              </Button>
              <Button
                size="sm"
                variant="ghost"
                icon={<Copy aria-hidden className="size-4" />}
                onClick={() =>
                  void navigator.clipboard.writeText(o.text).then(
                    () => notify({ title: t('ai.copied'), tone: 'success' }),
                    () => notify({ title: t('feed.actionFailed'), tone: 'danger' }),
                  )
                }
              >
                {t('ai.copy')}
              </Button>
            </div>
          </li>
        ))}
      </ol>
      {g.status === 'completed' && <p className="text-xs text-fg-muted">{t('ai.reviewNote')}</p>}
    </section>
  )
}
