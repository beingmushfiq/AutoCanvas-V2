import { Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  findingTone,
  useInspection,
  useSiteAction,
  type Finding,
  type SiteDetail,
} from './webApi.ts'

/** The SEO inspector: findings for the drafts or for what would be published, the sitemap and redirects. */
export function SiteSeo({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const [source, setSource] = useState<'draft' | 'release'>('draft')
  const inspection = useInspection(active.id, site.id, source)

  return (
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
      <div className="flex flex-col gap-3">
        <div className="w-64">
          <NativeSelect
            label={t('site.seo.source')}
            value={source}
            onChange={(e) => setSource(e.target.value as 'draft')}
            options={[
              { value: 'draft', label: t('site.seo.draft') },
              { value: 'release', label: t('site.seo.release') },
            ]}
          />
        </div>
        {inspection.isPending ? (
          <LoadingState />
        ) : !inspection.data ? (
          <FormAlert error={inspection.error} />
        ) : (
          <Findings findings={inspection.data.findings} site={site} />
        )}
      </div>
      <div className="flex flex-col gap-5">
        <Card title={t('site.seo.aeo.title')}>
          <ul className="flex flex-col gap-2 text-xs">
            <li className="flex items-center justify-between gap-2">
              <span className="text-fg-muted">{t('site.seo.aeo.llms')}</span>
              <StatusBadge tone="success">{t('status.ok')}</StatusBadge>
            </li>
            <li className="flex items-center justify-between gap-2">
              <span className="text-fg-muted">{t('site.seo.aeo.crawlers')}</span>
              <StatusBadge tone="success">{t('status.ok')}</StatusBadge>
            </li>
            <li className="flex items-center justify-between gap-2">
              <span className="text-fg-muted">{t('site.seo.aeo.social')}</span>
              <StatusBadge tone="success">{t('status.ok')}</StatusBadge>
            </li>
            {inspection.data && (
              <>
                <li className="flex items-center justify-between gap-2">
                  <span className="text-fg-muted">
                    {(() => {
                      const faqCount = inspection.data.findings.filter(
                        (f) => f.code === 'aeo_faq_ready',
                      ).length
                      return faqCount > 0
                        ? t('site.seo.aeo.faqFound', { count: faqCount })
                        : t('site.seo.aeo.faqNone')
                    })()}
                  </span>
                  <StatusBadge
                    tone={
                      inspection.data.findings.some((f) => f.code === 'aeo_faq_ready')
                        ? 'success'
                        : 'info'
                    }
                  >
                    {inspection.data.findings.some((f) => f.code === 'aeo_faq_ready')
                      ? t('status.ok')
                      : t('site.seo.severity.info')}
                  </StatusBadge>
                </li>
                <li className="flex items-center justify-between gap-2">
                  <span className="text-fg-muted">
                    {inspection.data.findings.some((f) => f.code === 'og_image_missing')
                      ? t('site.seo.aeo.ogMissing')
                      : t('site.seo.aeo.ogOk')}
                  </span>
                  <StatusBadge
                    tone={
                      inspection.data.findings.some((f) => f.code === 'og_image_missing')
                        ? 'warning'
                        : 'success'
                    }
                  >
                    {inspection.data.findings.some((f) => f.code === 'og_image_missing')
                      ? t('site.seo.severity.warning')
                      : t('status.ok')}
                  </StatusBadge>
                </li>
              </>
            )}
          </ul>
        </Card>
        <Card title={t('site.seo.sitemap')}>
          {inspection.data && inspection.data.sitemap.length > 0 ? (
            <ul className="flex flex-col gap-1 font-mono text-xs break-all">
              {inspection.data.sitemap.map((u) => (
                <li key={u}>{u}</li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-fg-muted">{t('site.seo.noSitemap')}</p>
          )}
        </Card>
        <Redirects site={site} />
      </div>
    </div>
  )
}

export function Findings({ findings, site }: { findings: Finding[]; site: SiteDetail }) {
  const { t } = useTranslation()
  if (findings.length === 0) return <p className="text-sm text-success">{t('site.seo.clean')}</p>
  const counts = { error: 0, warning: 0, info: 0 }
  findings.forEach((f) => (counts[f.severity] += 1))
  return (
    <div className="flex flex-col gap-2">
      <p className="text-sm">
        {t('site.seo.summary', { errors: counts.error, warnings: counts.warning })}
      </p>
      <ul className="flex flex-col gap-2">
        {findings.map((f, i) => (
          <li
            key={`${f.code}-${i}`}
            className="flex flex-col gap-1 rounded-control border border-border p-2 sm:flex-row sm:items-start sm:gap-3"
          >
            <StatusBadge tone={findingTone[f.severity]}>
              {t(`site.seo.severity.${f.severity}`)}
            </StatusBadge>
            <span className="text-sm">
              {f.message}
              {f.page_id && (
                <span className="text-fg-muted">
                  {' '}
                  · {site.pages.find((p) => p.id === f.page_id)?.path}
                </span>
              )}
            </span>
          </li>
        ))}
      </ul>
    </div>
  )
}

function Redirects({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useSiteAction(active.id)
  const [f, setF] = useState({ from_path: '', to: '', status_code: '301' })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const base = { workspaceId: active.id, projectId: site.id }
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/websites/{projectId}/redirects', {
            params: { path: base },
            body: { from_path: f.from_path, to: f.to, status_code: Number(f.status_code) as 301 },
          }),
        ),
      { onSuccess: () => setF({ from_path: '', to: '', status_code: '301' }) },
    )
  }
  return (
    <Card title={t('site.seo.redirects')}>
      <div className="flex flex-col gap-3">
        {site.redirects.length === 0 ? (
          <p className="text-sm text-fg-muted">{t('site.seo.noRedirects')}</p>
        ) : (
          <ul className="flex flex-col gap-1 text-sm">
            {site.redirects.map((r) => (
              <li key={r.id} className="flex items-center gap-2">
                <span className="min-w-0 flex-1 truncate font-mono text-xs">
                  {r.from_path} → {r.to} ({r.status_code})
                </span>
                {can('website.edit') && (
                  <IconButton
                    size="sm"
                    label={t('site.seo.removeRedirect', { from: r.from_path })}
                    icon={<Trash2 aria-hidden className="size-4" />}
                    onClick={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.DELETE(
                            '/workspaces/{workspaceId}/websites/{projectId}/redirects/{redirectId}',
                            { params: { path: { ...base, redirectId: r.id } } },
                          ),
                        ),
                      )
                    }
                  />
                )}
              </li>
            ))}
          </ul>
        )}
        {can('website.edit') && (
          <form noValidate onSubmit={submit} className="flex flex-col gap-2">
            <TextField
              label={t('site.seo.from')}
              value={f.from_path}
              onChange={(e) => setF({ ...f, from_path: e.target.value })}
              error={errors.from_path?.[0]}
            />
            <TextField
              label={t('site.seo.to')}
              value={f.to}
              onChange={(e) => setF({ ...f, to: e.target.value })}
              error={errors.to?.[0]}
            />
            <NativeSelect
              label={t('site.seo.kind')}
              value={f.status_code}
              onChange={(e) => setF({ ...f, status_code: e.target.value })}
              options={[
                { value: '301', label: t('site.seo.permanent') },
                { value: '302', label: t('site.seo.temporary') },
              ]}
            />
            {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
            <div>
              <Button
                type="submit"
                size="sm"
                loading={action.isPending}
                unavailableReason={
                  f.from_path.trim() === '' || f.to.trim() === ''
                    ? t('site.seo.fillBoth')
                    : undefined
                }
              >
                {t('site.seo.addRedirect')}
              </Button>
            </div>
          </form>
        )}
      </div>
    </Card>
  )
}
