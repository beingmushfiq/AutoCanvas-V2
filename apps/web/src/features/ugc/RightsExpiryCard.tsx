import { useQuery } from '@tanstack/react-query'
import { ShieldAlert } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Card } from '../../components/ui/Card.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

/** Licence-expiry dashboard for UGC managers (E16-06). */
export function RightsExpiryCard() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const query = useQuery({
    queryKey: ['workspaces', active.id, 'ugc', 'rights', 'expiring'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ugc/rights/expiring', {
          params: { path: { workspaceId: active.id }, query: { days: 30 } },
        }),
      ).data,
  })
  const rows = query.data ?? []
  if (rows.length === 0) return null

  return (
    <Card title={t('ugc.expiringTitle')}>
      <ul className="flex flex-col divide-y divide-border">
        {rows.map((g) => (
          <li key={g.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
            <div className="flex items-start gap-2">
              <ShieldAlert aria-hidden className="mt-0.5 size-4 shrink-0 text-warning" />
              <div>
                <Link
                  to={`/ugc-studio/campaigns/${g.campaign_id}`}
                  className="text-sm font-medium hover:text-accent"
                >
                  {g.campaign_name} · {g.creator_name}
                </Link>
                <p className="text-xs text-fg-muted">
                  {g.channels.join(', ')} ·{' '}
                  {new Date(`${g.ends_on}T00:00:00Z`).toLocaleDateString(i18n.language, {
                    dateStyle: 'medium',
                    timeZone: 'UTC',
                  })}
                </p>
              </div>
            </div>
            <StatusBadge
              tone={
                g.status === 'expired'
                  ? 'danger'
                  : g.status === 'expiring_soon'
                    ? 'warning'
                    : 'info'
              }
            >
              {g.days_remaining < 0
                ? t('ugc.expiredDaysAgo', { count: Math.abs(g.days_remaining) })
                : t('ugc.expiresInDays', { count: g.days_remaining })}
            </StatusBadge>
          </li>
        ))}
      </ul>
    </Card>
  )
}
