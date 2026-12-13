import { History } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useProfileVersions, type Brand } from './brandsApi.ts'

export function VersionHistory({ brand }: { brand: Brand }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const versions = useProfileVersions(active.id, brand.id)
  const when = (iso: string) =>
    new Date(iso).toLocaleString(i18n.language, { dateStyle: 'medium', timeStyle: 'short' })
  const tone = { draft: 'info', approved: 'success', superseded: 'pending' } as const

  return (
    <Card title={t('brands.history.title')}>
      <p className="mb-4 text-sm text-fg-muted">{t('brands.history.body')}</p>
      {versions.isPending && <LoadingState />}
      {versions.isSuccess && versions.data.length === 0 && (
        <EmptyState headingLevel={3} icon={History} title={t('brands.history.empty')} />
      )}
      <ol className="flex flex-col divide-y divide-border">
        {versions.data?.map((v) => (
          <li key={v.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div>
              <div className="font-medium text-fg">
                {t('brands.history.version', { version: v.version })}
              </div>
              <div className="text-xs text-fg-muted">
                {v.status === 'draft'
                  ? t('brands.history.draftBy', {
                      name: v.created_by ?? '—',
                      date: when(v.created_at),
                    })
                  : t('brands.history.approvedBy', {
                      name: v.approved_by ?? '—',
                      date: when(v.approved_at ?? v.created_at),
                    })}
              </div>
              {v.change_summary && <p className="mt-1 text-sm text-fg">{v.change_summary}</p>}
            </div>
            {v.status === 'superseded' ? (
              <span className="text-sm text-fg-muted">{t('brands.history.status.superseded')}</span>
            ) : (
              <StatusBadge tone={tone[v.status]}>
                {t(`brands.history.status.${v.status}`)}
              </StatusBadge>
            )}
          </li>
        ))}
      </ol>
    </Card>
  )
}
