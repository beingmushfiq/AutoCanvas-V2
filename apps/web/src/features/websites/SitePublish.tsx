import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { Findings } from './SiteSeo.tsx'
import {
  releaseTone,
  useInspection,
  useReleases,
  useSiteAction,
  type Domain,
  type Finding,
  type Release,
  type SiteDetail,
} from './webApi.ts'

/** Hosting, releases with rollback, custom domains and site health. */
export function SitePublish({ site }: { site: SiteDetail }) {
  const { can } = useWorkspace()
  return (
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
      <div className="flex flex-col gap-5">
        {site.hosting && can('website.publish') && <ReleaseBox site={site} />}
        <ReleaseHistory site={site} />
      </div>
      <div className="flex flex-col gap-5">
        <Hosting site={site} />
        {can('website.publish') && <Domains site={site} />}
        {site.live_release && <Health site={site} />}
      </div>
    </div>
  )
}

function ReleaseBox({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const check = useInspection(active.id, site.id, 'release')
  const action = useSiteAction(active.id)
  const [note, setNote] = useState('')
  const blocked: Finding[] =
    action.error instanceof ApiError && Array.isArray(action.error.details?.findings)
      ? (action.error.details.findings as Finding[])
      : []
  const errors = (check.data?.findings ?? []).filter((f) => f.severity === 'error').length
  return (
    <Card title={t('site.publish.title')}>
      <div className="flex flex-col gap-3">
        <p className="text-sm text-fg-muted">{t('site.publish.note')}</p>
        {check.isPending ? (
          <LoadingState />
        ) : (
          check.data && <Findings findings={check.data.findings} site={site} />
        )}
        <div className="flex flex-wrap items-end gap-2">
          <div className="w-72">
            <TextField
              label={t('site.publish.releaseNote')}
              value={note}
              maxLength={255}
              onChange={(e) => setNote(e.target.value)}
            />
          </div>
          <Button
            variant="primary"
            loading={action.isPending}
            unavailableReason={
              errors > 0 ? t('site.publish.fixFirst', { count: errors }) : undefined
            }
            onClick={() =>
              action.mutate(
                async () =>
                  unwrap(
                    await api.POST('/workspaces/{workspaceId}/websites/{projectId}/releases', {
                      params: { path: { workspaceId: active.id, projectId: site.id } },
                      body: { note: note || null },
                    }),
                  ),
                { onSuccess: () => setNote('') },
              )
            }
          >
            {t('site.publish.publish')}
          </Button>
        </div>
        {blocked.length > 0 ? (
          <Findings findings={blocked} site={site} />
        ) : (
          <FormAlert error={action.error} />
        )}
      </div>
    </Card>
  )
}

function ReleaseHistory({ site }: { site: SiteDetail }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const releases = useReleases(active.id, site.id)
  const [rollback, setRollback] = useState<Release | null>(null)
  const when = (iso: string) =>
    new Date(iso).toLocaleString(i18n.language, { dateStyle: 'medium', timeStyle: 'short' })
  if (releases.isPending) return <LoadingState />
  if (!releases.data) return <FormAlert error={releases.error} />
  return (
    <Card title={t('site.publish.releases')}>
      {releases.data.releases.length === 0 ? (
        <p className="text-sm text-fg-muted">{t('site.publish.noReleases')}</p>
      ) : (
        <ul className="flex flex-col gap-3">
          {releases.data.releases.map((r) => (
            <li
              key={r.id}
              className="flex flex-col gap-1 border-b border-border pb-3 last:border-0 last:pb-0"
            >
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-sm font-medium">
                  {t('site.publish.release', { number: r.number })}
                  {r.live && <span className="text-success"> · {t('site.publish.isLive')}</span>}
                </span>
                <StatusBadge tone={releaseTone[r.status]}>
                  {t(`site.publish.status.${r.status}`)}
                </StatusBadge>
              </div>
              <p className="text-xs text-fg-muted">
                {when(r.created_at)}
                {r.created_by ? ` · ${r.created_by}` : ''}
                {' · '}
                {t('site.publish.contents', {
                  pages: r.pages.length,
                  files: r.file_count,
                  size: (r.size_bytes / 1024).toLocaleString(i18n.language, {
                    maximumFractionDigits: 0,
                  }),
                })}
                {r.note ? ` · ${r.note}` : ''}
              </p>
              <p
                className="font-mono text-xs break-all text-fg-muted"
                title={t('site.publish.checksum')}
              >
                sha256 {r.checksum_sha256.slice(0, 16)}…
              </p>
              {r.error && <p className="text-xs text-danger">{r.error}</p>}
              {r.findings.length > 0 && (
                <p className="text-xs text-warning">
                  {t('site.publish.warnings', { count: r.findings.length })}
                </p>
              )}
              {can('website.publish') &&
                r.status === 'ready' &&
                !r.live &&
                r.provider === site.hosting?.provider && (
                  <div>
                    <Button size="sm" variant="ghost" onClick={() => setRollback(r)}>
                      {t('site.publish.rollback')}
                    </Button>
                  </div>
                )}
            </li>
          ))}
        </ul>
      )}
      {releases.data.events.length > 0 && (
        <details className="mt-4">
          <summary className="cursor-pointer text-sm font-medium">
            {t('site.publish.history')}
          </summary>
          <ul className="mt-2 flex flex-col gap-1 text-xs">
            {releases.data.events.map((e) => (
              <li key={e.id}>
                <span className="text-fg-muted">{when(e.created_at)} · </span>
                {e.message}
                {e.actor ? ` · ${e.actor}` : ''}
                {e.reason ? ` · ${t('site.publish.reason', { reason: e.reason })}` : ''}
              </li>
            ))}
          </ul>
        </details>
      )}
      {rollback && <Rollback site={site} release={rollback} onClose={() => setRollback(null)} />}
    </Card>
  )
}

function Rollback({
  site,
  release,
  onClose,
}: {
  site: SiteDetail
  release: Release
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useSiteAction(active.id)
  const [reason, setReason] = useState('')
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('site.publish.rollbackTitle', { number: release.number })}
      description={t('site.publish.rollbackNote')}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            variant="primary"
            loading={action.isPending}
            unavailableReason={reason.trim().length < 3 ? t('site.publish.reasonFirst') : undefined}
            onClick={() =>
              action.mutate(
                async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/websites/{projectId}/releases/{releaseId}/rollback',
                      {
                        params: {
                          path: {
                            workspaceId: active.id,
                            projectId: site.id,
                            releaseId: release.id,
                          },
                        },
                        body: { reason },
                      },
                    ),
                  ),
                { onSuccess: onClose },
              )
            }
          >
            {t('site.publish.rollbackConfirm', { number: release.number })}
          </Button>
        </>
      }
    >
      <TextArea
        label={t('site.publish.reasonLabel')}
        rows={3}
        maxLength={500}
        value={reason}
        onChange={(e) => setReason(e.target.value)}
      />
      <FormAlert error={action.error} />
    </Dialog>
  )
}

function Hosting({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useSiteAction(active.id)
  const [f, setF] = useState({
    provider: site.hosting?.provider ?? 'simulated',
    access_token: '',
    site_id: '',
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/websites/{projectId}/hosting', {
            params: { path: { workspaceId: active.id, projectId: site.id } },
            body: {
              provider: f.provider as 'netlify',
              access_token: f.access_token || null,
              site_id: f.site_id || null,
            },
          }),
        ),
      { onSuccess: () => setF({ ...f, access_token: '' }) },
    )
  }
  return (
    <Card title={t('site.hosting.title')}>
      <div className="flex flex-col gap-3">
        {site.hosting ? (
          <p className="text-sm">
            {t(`site.hosting.providers.${site.hosting.provider}`)}
            {site.hosting.staging_url && (
              <span className="block truncate text-xs text-fg-muted">
                {site.hosting.staging_url}
              </span>
            )}
          </p>
        ) : (
          <p className="text-sm text-fg-muted">{t('site.hosting.none')}</p>
        )}
        {can('connection.manage') ? (
          <form noValidate onSubmit={submit} className="flex flex-col gap-2">
            <NativeSelect
              label={t('site.hosting.provider')}
              value={f.provider}
              onChange={(e) => setF({ ...f, provider: e.target.value as 'simulated' })}
              options={(['simulated', 'netlify'] as const).map((k) => ({
                value: k,
                label: t(`site.hosting.providers.${k}`),
              }))}
            />
            {f.provider === 'netlify' && (
              <>
                <TextField
                  label={t('site.hosting.token')}
                  hint={t('site.hosting.tokenHint')}
                  type="password"
                  autoComplete="off"
                  value={f.access_token}
                  onChange={(e) => setF({ ...f, access_token: e.target.value })}
                  error={errors.access_token?.[0]}
                />
                <TextField
                  label={t('site.hosting.siteId')}
                  hint={t('site.hosting.siteIdHint')}
                  value={f.site_id}
                  onChange={(e) => setF({ ...f, site_id: e.target.value })}
                />
              </>
            )}
            {f.provider === 'simulated' && <Notice>{t('site.hosting.simulatedNote')}</Notice>}
            {site.hosting && site.hosting.provider !== f.provider && site.live_release && (
              <Notice tone="warning">{t('site.hosting.switchNote')}</Notice>
            )}
            {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
            <div>
              <Button type="submit" size="sm" loading={action.isPending}>
                {site.hosting ? t('site.hosting.reconnect') : t('site.hosting.connect')}
              </Button>
            </div>
          </form>
        ) : (
          !site.hosting && <p className="text-sm text-fg-muted">{t('site.hosting.askAdmin')}</p>
        )}
      </div>
    </Card>
  )
}

function Domains({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useSiteAction(active.id)
  const [hostname, setHostname] = useState('')
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  return (
    <Card title={t('site.domains.title')}>
      <div className="flex flex-col gap-3">
        <p className="text-sm text-fg-muted">{t('site.domains.note')}</p>
        {site.domains.map((d) => (
          <DomainRow key={d.id} site={site} domain={d} />
        ))}
        <form
          noValidate
          className="flex flex-col gap-2"
          onSubmit={(e) => {
            e.preventDefault()
            action.mutate(
              async () =>
                unwrap(
                  await api.POST('/workspaces/{workspaceId}/websites/{projectId}/domains', {
                    params: { path: { workspaceId: active.id, projectId: site.id } },
                    body: { hostname },
                  }),
                ),
              { onSuccess: () => setHostname('') },
            )
          }}
        >
          <TextField
            label={t('site.domains.hostname')}
            placeholder="www.example.com"
            value={hostname}
            onChange={(e) => setHostname(e.target.value)}
            error={errors.hostname?.[0]}
          />
          {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
          <div>
            <Button
              type="submit"
              size="sm"
              loading={action.isPending}
              unavailableReason={
                hostname.trim() === '' ? t('site.domains.hostnameFirst') : undefined
              }
            >
              {t('site.domains.add')}
            </Button>
          </div>
        </form>
      </div>
    </Card>
  )
}

function DomainRow({ site, domain: d }: { site: SiteDetail; domain: Domain }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const action = useSiteAction(active.id)
  const path = { params: { path: { workspaceId: active.id, projectId: site.id, domainId: d.id } } }
  const tone = d.status === 'active' ? 'success' : d.status === 'failed' ? 'warning' : 'pending'
  return (
    <div className="flex flex-col gap-2 rounded-control border border-border p-3">
      <div className="flex items-center justify-between gap-2">
        <span className="truncate text-sm font-medium">{d.hostname}</span>
        <StatusBadge tone={tone}>{t(`site.domains.status.${d.status}`)}</StatusBadge>
      </div>
      {d.status === 'active' && (
        <p className="text-xs text-fg-muted">
          {t('site.domains.ssl', { status: t(`site.domains.sslStatus.${d.ssl_status}`) })}
        </p>
      )}
      {d.records.length > 0 && (
        <dl className="flex flex-col gap-1 text-xs">
          {d.records.map((r) => (
            <div key={r.type} className="rounded-control bg-surface-muted p-2">
              <dt className="font-medium">{t('site.domains.record', { type: r.type })}</dt>
              <dd className="font-mono break-all">{r.name}</dd>
              <dd className="font-mono break-all">{r.value}</dd>
            </div>
          ))}
        </dl>
      )}
      {d.token_expires_at && (
        <p className="text-xs text-fg-muted">
          {t('site.domains.expires', {
            date: new Date(d.token_expires_at).toLocaleString(i18n.language, {
              dateStyle: 'medium',
              timeStyle: 'short',
            }),
          })}
        </p>
      )}
      {d.last_error && <p className="text-xs text-warning">{d.last_error}</p>}
      <div className="flex flex-wrap gap-1">
        {d.status !== 'active' && (
          <Button
            size="sm"
            variant="primary"
            loading={action.isPending}
            onClick={() =>
              action.mutate(async () =>
                unwrap(
                  await api.POST(
                    '/workspaces/{workspaceId}/websites/{projectId}/domains/{domainId}/verify',
                    path,
                  ),
                ),
              )
            }
          >
            {t('site.domains.verify')}
          </Button>
        )}
        {d.verified_at === null && (
          <Button
            size="sm"
            variant="ghost"
            onClick={() =>
              action.mutate(async () =>
                unwrap(
                  await api.POST(
                    '/workspaces/{workspaceId}/websites/{projectId}/domains/{domainId}/token',
                    path,
                  ),
                ),
              )
            }
          >
            {t('site.domains.newCode')}
          </Button>
        )}
        <Button
          size="sm"
          variant="ghost"
          onClick={() =>
            action.mutate(async () =>
              unwrap(
                await api.DELETE(
                  '/workspaces/{workspaceId}/websites/{projectId}/domains/{domainId}',
                  path,
                ),
              ),
            )
          }
        >
          {t('site.domains.remove')}
        </Button>
      </div>
      <FormAlert error={action.error} />
    </div>
  )
}

function Health({ site }: { site: SiteDetail }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useSiteAction(active.id)
  const h = site.health
  return (
    <Card title={t('site.health.title')}>
      <div className="flex flex-col gap-2 text-sm">
        <StatusBadge tone={h.status === 'down' ? 'danger' : h.status === 'ok' ? 'success' : 'info'}>
          {t(`site.health.status.${h.status ?? 'unknown'}`)}
        </StatusBadge>
        {h.error && <p className="text-xs text-danger">{h.error}</p>}
        {h.checked_at && (
          <p className="text-xs text-fg-muted">
            {t('site.health.checked', {
              date: new Date(h.checked_at).toLocaleString(i18n.language, {
                dateStyle: 'medium',
                timeStyle: 'short',
              }),
            })}
          </p>
        )}
        {can('website.publish') && (
          <div>
            <Button
              size="sm"
              variant="ghost"
              loading={action.isPending}
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST('/workspaces/{workspaceId}/websites/{projectId}/health', {
                      params: { path: { workspaceId: active.id, projectId: site.id } },
                    }),
                  ),
                )
              }
            >
              {t('site.health.check')}
            </Button>
          </div>
        )}
      </div>
    </Card>
  )
}
