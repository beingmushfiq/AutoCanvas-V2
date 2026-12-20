import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { siteKeys, type SiteDetail } from './webApi.ts'

/** CMS collections, scheduled entries, and workspace-reusable page templates (Stage 16). */
export function SiteCms({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [selectedCollection, setSelectedCollection] = useState<string>('')
  const [colName, setColName] = useState('')
  const [colSlug, setColSlug] = useState('')
  const [colDesc, setColDesc] = useState('')
  const [entryTitle, setEntryTitle] = useState('')
  const [entrySummary, setEntrySummary] = useState('')
  const [entryBody, setEntryBody] = useState('')
  const [entryStatus, setEntryStatus] = useState<'draft' | 'scheduled' | 'published'>('draft')
  const [publishAt, setPublishAt] = useState('')
  const [tplName, setTplName] = useState('')
  const [tplHeading, setTplHeading] = useState('')
  const [fromTplId, setFromTplId] = useState('')
  const [newPath, setNewPath] = useState('/landing')
  const [newTitle, setNewTitle] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const collections = useQuery({
    queryKey: [...siteKeys.site(active.id, site.id), 'collections'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/collections', {
          params: { path: { workspaceId: active.id, projectId: site.id } },
        }),
      ).data,
  })

  const activeCollectionId = selectedCollection || collections.data?.[0]?.id || ''

  const entries = useQuery({
    queryKey: [...siteKeys.site(active.id, site.id), 'collections', activeCollectionId, 'entries'],
    enabled: activeCollectionId !== '',
    queryFn: async () =>
      unwrap(
        await api.GET(
          '/workspaces/{workspaceId}/websites/{projectId}/collections/{collectionId}/entries',
          {
            params: {
              path: {
                workspaceId: active.id,
                projectId: site.id,
                collectionId: activeCollectionId,
              },
            },
          },
        ),
      ).data,
  })

  const templates = useQuery({
    queryKey: [...siteKeys.all(active.id), 'templates'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/templates', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  async function run(fn: () => Promise<unknown>) {
    setBusy(true)
    setError(null)
    try {
      await fn()
      await qc.invalidateQueries({ queryKey: siteKeys.all(active.id) })
    } catch (e) {
      setError(e)
    } finally {
      setBusy(false)
    }
  }

  async function createCollection(e: FormEvent) {
    e.preventDefault()
    await run(async () => {
      const res = unwrap(
        await api.POST('/workspaces/{workspaceId}/websites/{projectId}/collections', {
          params: { path: { workspaceId: active.id, projectId: site.id } },
          body: {
            name: colName,
            ...(colSlug.trim() ? { slug: colSlug.trim() } : {}),
            ...(colDesc.trim() ? { description: colDesc.trim() } : {}),
          },
        }),
      )
      if (res.data) setSelectedCollection(res.data.id)
      setColName('')
      setColSlug('')
      setColDesc('')
    })
  }

  async function createEntry(e: FormEvent) {
    e.preventDefault()
    if (!activeCollectionId) return
    await run(async () => {
      unwrap(
        await api.POST(
          '/workspaces/{workspaceId}/websites/{projectId}/collections/{collectionId}/entries',
          {
            params: {
              path: {
                workspaceId: active.id,
                projectId: site.id,
                collectionId: activeCollectionId,
              },
            },
            body: {
              title: entryTitle,
              summary: entrySummary || null,
              body: entryBody,
              status: entryStatus,
              publish_at: entryStatus === 'scheduled' && publishAt ? publishAt : null,
            },
          },
        ),
      )
      setEntryTitle('')
      setEntrySummary('')
      setEntryBody('')
      setPublishAt('')
    })
  }

  async function saveTemplate(e: FormEvent) {
    e.preventDefault()
    await run(async () => {
      const created = unwrap(
        await api.POST('/workspaces/{workspaceId}/websites/templates', {
          params: { path: { workspaceId: active.id } },
          body: {
            name: tplName,
            kind: 'page',
            sections: [{ type: 'hero', heading: tplHeading }],
          },
        }),
      )
      if (created.data) setFromTplId(created.data.id)
      setTplName('')
      setTplHeading('')
    })
  }

  async function stampPage(e: FormEvent) {
    e.preventDefault()
    const targetId = fromTplId || templates.data?.[0]?.id
    if (!targetId) return
    await run(async () => {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/websites/{projectId}/pages/from-template', {
          params: { path: { workspaceId: active.id, projectId: site.id } },
          body: { template_id: targetId, path: newPath, title: newTitle },
        }),
      )
      setNewTitle('')
    })
  }

  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <div className="flex flex-col gap-5">
        <Card title={t('site.cms.collectionsTitle')}>
          <p className="mb-3 text-sm text-fg-muted">{t('site.cms.collectionsNote')}</p>
          <FormAlert error={error} />
          <form onSubmit={createCollection} className="mb-4 flex flex-col gap-2">
            <TextField
              label={t('site.cms.name')}
              value={colName}
              onChange={(e) => setColName(e.target.value)}
              required
            />
            <div className="grid gap-2 sm:grid-cols-2">
              <TextField
                label={t('site.cms.slug')}
                value={colSlug}
                onChange={(e) => setColSlug(e.target.value)}
              />
              <TextField
                label={t('site.cms.description')}
                value={colDesc}
                onChange={(e) => setColDesc(e.target.value)}
              />
            </div>
            <div>
              <Button type="submit" disabled={busy || !colName.trim()}>
                {t('site.cms.createCollection')}
              </Button>
            </div>
          </form>
          {(collections.data ?? []).length === 0 ? (
            <p className="text-sm text-fg-muted">{t('site.cms.none')}</p>
          ) : (
            <ul className="flex flex-col gap-2">
              {collections.data?.map((c) => (
                <li
                  key={c.id}
                  className="flex items-center justify-between gap-2 rounded-card border border-border p-2.5 text-sm"
                >
                  <button
                    type="button"
                    onClick={() => setSelectedCollection(c.id)}
                    className="text-left font-medium hover:underline"
                  >
                    {c.name} <span className="text-xs text-fg-muted">/{c.slug}</span>
                  </button>
                  <div className="flex items-center gap-2">
                    <span className="text-xs text-fg-muted tabular-nums">{c.entry_count ?? 0}</span>
                    <Button
                      variant="ghost"
                      size="sm"
                      disabled={busy}
                      onClick={() =>
                        run(() =>
                          api.DELETE(
                            '/workspaces/{workspaceId}/websites/{projectId}/collections/{collectionId}',
                            {
                              params: {
                                path: {
                                  workspaceId: active.id,
                                  projectId: site.id,
                                  collectionId: c.id,
                                },
                              },
                            },
                          ),
                        )
                      }
                    >
                      {t('site.cms.delete')}
                    </Button>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </Card>

        {activeCollectionId && (
          <Card title={t('site.cms.entries')}>
            <form onSubmit={createEntry} className="mb-4 flex flex-col gap-2">
              <TextField
                label={t('site.cms.entryTitle')}
                value={entryTitle}
                onChange={(e) => setEntryTitle(e.target.value)}
                required
              />
              <TextField
                label={t('site.cms.entrySummary')}
                value={entrySummary}
                onChange={(e) => setEntrySummary(e.target.value)}
              />
              <TextArea
                label={t('site.cms.entryBody')}
                value={entryBody}
                onChange={(e) => setEntryBody(e.target.value)}
                rows={3}
                required
              />
              <div className="grid gap-2 sm:grid-cols-2">
                <NativeSelect
                  label={t('site.cms.entryStatus')}
                  value={entryStatus}
                  onChange={(e) =>
                    setEntryStatus(e.target.value as 'draft' | 'scheduled' | 'published')
                  }
                  options={[
                    { value: 'draft', label: t('site.cms.statuses.draft') },
                    { value: 'scheduled', label: t('site.cms.statuses.scheduled') },
                    { value: 'published', label: t('site.cms.statuses.published') },
                  ]}
                />
                {entryStatus === 'scheduled' && (
                  <TextField
                    type="datetime-local"
                    label={t('site.cms.publishAt')}
                    value={publishAt}
                    onChange={(e) => setPublishAt(e.target.value)}
                    required
                  />
                )}
              </div>
              <div>
                <Button type="submit" disabled={busy || !entryTitle.trim() || !entryBody.trim()}>
                  {t('site.cms.addEntry')}
                </Button>
              </div>
            </form>
            {(entries.data ?? []).length === 0 ? (
              <p className="text-sm text-fg-muted">{t('site.cms.noEntries')}</p>
            ) : (
              <ul className="flex flex-col gap-2">
                {entries.data?.map((en) => (
                  <li
                    key={en.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-card border border-border p-2.5 text-sm"
                  >
                    <div>
                      <p className="font-medium">{en.title}</p>
                      <p className="text-xs text-fg-muted">/{en.slug}</p>
                    </div>
                    <div className="flex items-center gap-2">
                      <StatusBadge
                        tone={
                          en.status === 'published'
                            ? 'success'
                            : en.status === 'scheduled'
                              ? 'pending'
                              : 'info'
                        }
                      >
                        {t(`site.cms.statuses.${en.status}`)}
                      </StatusBadge>
                      {en.status !== 'published' && (
                        <Button
                          variant="secondary"
                          size="sm"
                          disabled={busy}
                          onClick={() =>
                            run(() =>
                              api.PATCH(
                                '/workspaces/{workspaceId}/websites/{projectId}/collections/{collectionId}/entries/{entryId}',
                                {
                                  params: {
                                    path: {
                                      workspaceId: active.id,
                                      projectId: site.id,
                                      collectionId: activeCollectionId,
                                      entryId: en.id,
                                    },
                                  },
                                  body: { status: 'published' },
                                },
                              ),
                            )
                          }
                        >
                          {t('site.cms.publishNow')}
                        </Button>
                      )}
                      <Button
                        variant="ghost"
                        size="sm"
                        disabled={busy}
                        onClick={() =>
                          run(() =>
                            api.DELETE(
                              '/workspaces/{workspaceId}/websites/{projectId}/collections/{collectionId}/entries/{entryId}',
                              {
                                params: {
                                  path: {
                                    workspaceId: active.id,
                                    projectId: site.id,
                                    collectionId: activeCollectionId,
                                    entryId: en.id,
                                  },
                                },
                              },
                            ),
                          )
                        }
                      >
                        {t('site.cms.delete')}
                      </Button>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
      </div>

      <Card title={t('site.templates.title')}>
        <p className="mb-3 text-sm text-fg-muted">{t('site.templates.note')}</p>
        <form onSubmit={saveTemplate} className="mb-5 flex flex-col gap-2">
          <TextField
            label={t('site.templates.name')}
            value={tplName}
            onChange={(e) => setTplName(e.target.value)}
            required
          />
          <TextField
            label={t('site.templates.heading')}
            value={tplHeading}
            onChange={(e) => setTplHeading(e.target.value)}
            required
          />
          <div>
            <Button type="submit" disabled={busy || !tplName.trim() || !tplHeading.trim()}>
              {t('site.templates.save')}
            </Button>
          </div>
        </form>
        {(templates.data ?? []).length === 0 ? (
          <p className="text-sm text-fg-muted">{t('site.templates.none')}</p>
        ) : (
          <>
            <ul className="mb-4 flex flex-col gap-2">
              {templates.data?.map((tpl) => (
                <li
                  key={tpl.id}
                  className="flex items-center justify-between gap-2 rounded-card border border-border p-2.5 text-sm"
                >
                  <span className="font-medium">{tpl.name}</span>
                  <Button
                    variant="ghost"
                    size="sm"
                    disabled={busy}
                    onClick={() =>
                      run(() =>
                        api.DELETE('/workspaces/{workspaceId}/websites/templates/{templateId}', {
                          params: { path: { workspaceId: active.id, templateId: tpl.id } },
                        }),
                      )
                    }
                  >
                    {t('site.templates.delete')}
                  </Button>
                </li>
              ))}
            </ul>
            <form onSubmit={stampPage} className="flex flex-col gap-2 border-t border-border pt-4">
              <NativeSelect
                label={t('site.templates.title')}
                value={fromTplId || templates.data?.[0]?.id || ''}
                onChange={(e) => setFromTplId(e.target.value)}
                options={(templates.data ?? []).map((tpl) => ({ value: tpl.id, label: tpl.name }))}
              />
              <div className="grid gap-2 sm:grid-cols-2">
                <TextField
                  label={t('site.templates.pagePath')}
                  value={newPath}
                  onChange={(e) => setNewPath(e.target.value)}
                  required
                />
                <TextField
                  label={t('site.templates.pageTitle')}
                  value={newTitle}
                  onChange={(e) => setNewTitle(e.target.value)}
                  required
                />
              </div>
              <div>
                <Button type="submit" variant="secondary" disabled={busy || !newTitle.trim()}>
                  {t('site.templates.use')}
                </Button>
              </div>
            </form>
          </>
        )}
      </Card>
    </div>
  )
}
