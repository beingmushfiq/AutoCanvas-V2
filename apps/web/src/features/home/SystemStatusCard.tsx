import { useQuery } from '@tanstack/react-query'
import { RefreshCw } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Card } from '../../components/ui/Card.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { api } from '../../lib/api.ts'

type CheckState = 'ok' | 'unavailable'

interface Readiness {
  checks: Record<string, CheckState>
  checkedAt: Date
}

/** Live readiness from GET /api/v1/health/ready: a real signal, never a fabricated metric. */
async function fetchReadiness(): Promise<Readiness> {
  const { data, error } = await api.GET('/health/ready')
  const body = data ?? error // 503 still returns per-check states
  if (!body || !('checks' in body)) throw new Error('Unexpected readiness response')
  return { checks: body.checks, checkedAt: new Date() }
}

export function SystemStatusCard() {
  const { t, i18n } = useTranslation()
  const query = useQuery({ queryKey: ['health', 'ready'], queryFn: fetchReadiness, retry: false })

  const rows: { key: string; label: string }[] = [
    { key: 'database', label: t('status.database') },
    { key: 'cache', label: t('status.cache') },
  ]

  return (
    <Card
      title={t('status.title')}
      actions={
        <IconButton
          size="sm"
          label={t('status.refresh')}
          icon={<RefreshCw aria-hidden className="size-4" />}
          loading={query.isFetching}
          onClick={() => void query.refetch()}
        />
      }
    >
      <dl className="flex flex-col gap-3" aria-busy={query.isPending}>
        <div className="flex items-center justify-between gap-4">
          <dt className="text-sm text-fg-muted">{t('status.api')}</dt>
          <dd>
            {query.isPending ? (
              <StatusBadge tone="pending">{t('status.checking')}</StatusBadge>
            ) : query.isError ? (
              <StatusBadge tone="danger">{t('status.unavailable')}</StatusBadge>
            ) : (
              <StatusBadge tone="success">{t('status.ok')}</StatusBadge>
            )}
          </dd>
        </div>
        {query.isSuccess &&
          rows.map((row) => {
            const state = query.data.checks[row.key]
            return (
              <div key={row.key} className="flex items-center justify-between gap-4">
                <dt className="text-sm text-fg-muted">{row.label}</dt>
                <dd>
                  {state === 'ok' ? (
                    <StatusBadge tone="success">{t('status.ok')}</StatusBadge>
                  ) : (
                    <StatusBadge tone="danger">{t('status.unavailable')}</StatusBadge>
                  )}
                </dd>
              </div>
            )
          })}
      </dl>
      {query.isError && <p className="mt-3 text-sm text-fg-muted">{t('status.unreachable')}</p>}
      {query.isSuccess && (
        <p className="mt-4 text-xs text-fg-muted">
          {t('status.lastChecked', {
            time: query.data.checkedAt.toLocaleTimeString(i18n.language, {
              hour: '2-digit',
              minute: '2-digit',
              second: '2-digit',
            }),
          })}
        </p>
      )}
    </Card>
  )
}
