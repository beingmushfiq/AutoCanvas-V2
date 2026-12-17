import { Globe, Plus } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useBrands } from '../brands/brandsApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useSiteAction, useSites, type Site } from './webApi.ts'

const SITE_TYPES = ['business', 'landing', 'portfolio', 'event', 'nonprofit', 'personal'] as const

/** Website Studio (WEBSITE_STUDIO.md §6): the workspace's sites. */
export function WebsitesPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.websites.label'))
  const { active, can } = useWorkspace()
  const sites = useSites(active.id)
  const [creating, setCreating] = useState(false)

  if (!active.features.includes('website')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState icon={Globe} title={t('site.offTitle')} body={t('site.offBody')} />
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('nav.modules.websites.label')}
        description={t('site.description')}
        actions={
          can('website.edit') ? (
            <Button
              variant="primary"
              icon={<Plus aria-hidden className="size-4" />}
              onClick={() => setCreating(true)}
            >
              {t('site.new')}
            </Button>
          ) : null
        }
      />
      {sites.isPending ? (
        <LoadingState />
      ) : !sites.data ? (
        <FormAlert error={sites.error} />
      ) : sites.data.length === 0 ? (
        <EmptyState icon={Globe} title={t('site.emptyTitle')} body={t('site.emptyBody')} />
      ) : (
        <ul className="grid gap-4 md:grid-cols-2">
          {sites.data.map((s) => (
            <li key={s.id}>
              <SiteCard site={s} />
            </li>
          ))}
        </ul>
      )}
      {creating && <NewSite onClose={() => setCreating(false)} />}
    </div>
  )
}

function SiteCard({ site }: { site: Site }) {
  const { t } = useTranslation()
  return (
    <section
      aria-labelledby={`site-${site.id}`}
      className="flex h-full flex-col gap-2 rounded-card border border-border bg-surface p-4"
    >
      <div className="flex items-start justify-between gap-2">
        <h2 id={`site-${site.id}`} className="font-medium">
          <Link to={`/websites/${site.id}`} className="hover:underline">
            {site.name}
          </Link>
        </h2>
        {site.live_release ? (
          <StatusBadge tone={site.health.status === 'down' ? 'danger' : 'success'}>
            {site.health.status === 'down'
              ? t('site.down')
              : t('site.live', { number: site.live_release.number })}
          </StatusBadge>
        ) : (
          <StatusBadge tone="info">{t('site.notPublished')}</StatusBadge>
        )}
      </div>
      <p className="text-xs text-fg-muted">
        {t(`site.types.${site.site_type}`)}
        {site.client_name ? ` · ${t('site.forClient', { name: site.client_name })}` : ''}
        {' · '}
        {t('site.pageCount', { count: site.counts.pages })}
        {site.counts.in_review > 0
          ? ` · ${t('site.inReviewCount', { count: site.counts.in_review })}`
          : ''}
      </p>
      {site.live_url && (
        <a
          href={site.live_url}
          target="_blank"
          rel="noreferrer"
          className="truncate text-sm text-accent hover:underline"
        >
          {site.live_url}
        </a>
      )}
    </section>
  )
}

function NewSite({ onClose }: { onClose: () => void }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const navigate = useNavigate()
  const brands = useBrands(active.id)
  const action = useSiteAction(active.id)
  const [f, setF] = useState({ name: '', site_type: 'business', brand_id: '', client_name: '' })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/websites', {
            params: { path: { workspaceId: active.id } },
            body: {
              name: f.name,
              site_type: f.site_type as 'business',
              brand_id: f.brand_id || null,
              client_name: f.client_name || null,
            },
          }),
        ).data,
      { onSuccess: (s) => navigate(`/websites/${(s as Site).id}`) },
    )
  }
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('site.new')}
      description={t('site.newNote')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <TextField
          label={t('site.name')}
          value={f.name}
          maxLength={120}
          onChange={(e) => setF({ ...f, name: e.target.value })}
          error={errors.name?.[0]}
        />
        <NativeSelect
          label={t('site.type')}
          value={f.site_type}
          onChange={(e) => setF({ ...f, site_type: e.target.value })}
          options={SITE_TYPES.map((k) => ({ value: k, label: t(`site.types.${k}`) }))}
        />
        <NativeSelect
          label={t('site.brand')}
          value={f.brand_id}
          onChange={(e) => setF({ ...f, brand_id: e.target.value })}
          options={[
            { value: '', label: t('site.noBrand') },
            ...(brands.data ?? []).map((b) => ({ value: b.id, label: b.name })),
          ]}
        />
        <TextField
          label={t('site.client')}
          hint={t('site.clientHint')}
          value={f.client_name}
          onChange={(e) => setF({ ...f, client_name: e.target.value })}
        />
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={f.name.trim() === '' ? t('site.nameFirst') : undefined}
          >
            {t('site.create')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}
