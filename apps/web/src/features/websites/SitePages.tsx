import { ArrowDown, ArrowUp, FileText } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { PageEditor } from './PageEditor.tsx'
import { pageTone, useSiteAction, type SiteDetail, type SitePage } from './webApi.ts'

/** The sitemap: pages in navigation order, with their review state. */
export function SitePages({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const action = useSiteAction(active.id)
  const selected = site.pages.find((p) => p.id === params.get('page')) ?? site.pages[0] ?? null
  const select = (id: string) => setParams({ page: id }, { replace: true })
  const move = (index: number, by: number) => {
    const ids = site.pages.map((p) => p.id)
    const [id] = ids.splice(index, 1)
    if (id === undefined) return
    ids.splice(index + by, 0, id)
    action.mutate(async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/websites/{projectId}/pages/order', {
          params: { path: { workspaceId: active.id, projectId: site.id } },
          body: { page_ids: ids },
        }),
      ),
    )
  }

  return (
    <div className="grid gap-5 lg:grid-cols-[18rem_minmax(0,1fr)]">
      <div className="flex flex-col gap-3">
        <h2 className="text-sm font-semibold">{t('site.pages.sitemap')}</h2>
        {site.pages.length === 0 ? (
          <p className="text-sm text-fg-muted">{t('site.pages.none')}</p>
        ) : (
          <ol className="flex flex-col gap-1">
            {site.pages.map((p, i) => (
              <li key={p.id} className="flex items-center gap-1">
                <button
                  type="button"
                  onClick={() => select(p.id)}
                  aria-current={selected?.id === p.id ? 'page' : undefined}
                  className={cn(
                    'flex min-w-0 flex-1 flex-col rounded-control px-2 py-1.5 text-start hover:bg-surface-muted',
                    selected?.id === p.id && 'bg-surface-muted',
                  )}
                  style={{
                    paddingInlineStart: `${0.5 + Math.max(0, p.path.split('/').length - 2) * 0.75}rem`,
                  }}
                >
                  <span className="truncate text-sm font-medium">{p.title}</span>
                  <span className="flex items-center gap-2 text-xs text-fg-muted">
                    <span className="truncate font-mono">{p.path}</span>
                    {p.live && <span>· {t('site.pages.live')}</span>}
                  </span>
                </button>
                <PageStatus page={p} />
                {can('website.edit') && (
                  <span className="flex flex-col">
                    <IconButton
                      size="sm"
                      label={t('site.pages.moveUp', { title: p.title })}
                      icon={<ArrowUp aria-hidden className="size-3.5" />}
                      disabled={i === 0}
                      onClick={() => move(i, -1)}
                    />
                    <IconButton
                      size="sm"
                      label={t('site.pages.moveDown', { title: p.title })}
                      icon={<ArrowDown aria-hidden className="size-3.5" />}
                      disabled={i === site.pages.length - 1}
                      onClick={() => move(i, 1)}
                    />
                  </span>
                )}
              </li>
            ))}
          </ol>
        )}
        {can('website.edit') && <NewPage site={site} onCreated={select} />}
      </div>
      {selected ? (
        <PageEditor key={selected.id} site={site} page={selected} />
      ) : (
        <EmptyState
          icon={FileText}
          title={t('site.pages.emptyTitle')}
          body={t('site.pages.emptyBody')}
        />
      )}
    </div>
  )
}

function PageStatus({ page }: { page: SitePage }) {
  const { t } = useTranslation()
  return (
    <StatusBadge tone={pageTone[page.status]}>{t(`site.pageStatus.${page.status}`)}</StatusBadge>
  )
}

function NewPage({ site, onCreated }: { site: SiteDetail; onCreated: (id: string) => void }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useSiteAction(active.id)
  const [f, setF] = useState({ title: '', path: site.pages.length === 0 ? '/' : '' })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/websites/{projectId}/pages', {
            params: { path: { workspaceId: active.id, projectId: site.id } },
            body: { title: f.title, path: f.path },
          }),
        ).data,
      {
        onSuccess: (p) => {
          setF({ title: '', path: '' })
          onCreated((p as SitePage).id)
        },
      },
    )
  }
  return (
    <form
      noValidate
      onSubmit={submit}
      className="flex flex-col gap-2 rounded-control border border-border p-3"
    >
      <p className="text-sm font-medium">{t('site.pages.add')}</p>
      <TextField
        label={t('site.pages.title')}
        value={f.title}
        onChange={(e) => {
          const title = e.target.value
          // Follow the title until someone edits the path themselves.
          const follows = f.path === '' || f.path === autoPath(f.title)
          setF({ title, path: follows && site.pages.length > 0 ? autoPath(title) : f.path })
        }}
        error={errors.title?.[0]}
      />
      <TextField
        label={t('site.pages.path')}
        hint={t('site.pages.pathHint')}
        value={f.path}
        onChange={(e) => setF({ ...f, path: e.target.value })}
        error={errors.path?.[0]}
      />
      {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
      <div>
        <Button
          type="submit"
          size="sm"
          loading={action.isPending}
          unavailableReason={f.title.trim() === '' ? t('site.pages.titleFirst') : undefined}
        >
          {t('site.pages.addButton')}
        </Button>
      </div>
    </form>
  )
}

function autoPath(title: string): string {
  return (
    '/' +
    title
      .toLowerCase()
      .trim()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-|-$/g, '')
  )
}
