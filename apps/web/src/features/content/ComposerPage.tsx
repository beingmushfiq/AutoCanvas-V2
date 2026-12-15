import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ChevronLeft, CircleAlert, ImagePlus, X } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { CommentsPanel } from '../collaboration/CommentsPanel.tsx'
import { NotFoundPage } from '../../app/pages/NotFoundPage.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { MediaPickerDialog } from '../media/MediaPickerDialog.tsx'
import type { MediaAsset } from '../media/mediaApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { contentKeys, useBrandAccounts, useContent, type ContentItem } from './contentApi.ts'
import { ContentStatusBadge } from './ContentStatusBadge.tsx'
import { PublishingPanel, ReviewPanel } from './PublishingPanel.tsx'

interface Draft {
  brandId: string
  title: string
  text: string
  media: { id: string; filename: string; thumbnail: string | null }[]
  destinations: Record<string, string> // account id -> text override ('' = use main text)
}

function fromItem(item: ContentItem): Draft {
  const v = item.current_version
  return {
    brandId: item.brand_id,
    title: item.title,
    text: v.text,
    media: v.media.map((m) => ({ id: m.id, filename: m.filename, thumbnail: m.thumbnail_url })),
    destinations: Object.fromEntries(
      v.destinations.map((d) => [d.social_account_id, d.text_override ?? '']),
    ),
  }
}

export function ComposerPage() {
  const { contentId } = useParams()
  return contentId ? <ExistingContent contentId={contentId} /> : <NewContent />
}

function NewContent() {
  const { loaded } = useActiveBrand()
  // Wait for brands so the draft starts on the active brand.
  if (!loaded)
    return (
      <div className="p-8">
        <LoadingState />
      </div>
    )
  return <Composer item={null} />
}

function ExistingContent({ contentId }: { contentId: string }) {
  const { active } = useWorkspace()
  const query = useContent(active.id, contentId)
  if (query.isPending)
    return (
      <div className="p-8">
        <LoadingState />
      </div>
    )
  if (query.error instanceof ApiError && query.error.status === 404) return <NotFoundPage />
  if (query.isError)
    return (
      <ErrorState
        requestId={query.error instanceof ApiError ? query.error.requestId : undefined}
        onRetry={() => void query.refetch()}
      />
    )
  // Re-mount the editor when a new version arrives, so it never shows stale text.
  return <Composer key={query.data.current_version.id} item={query.data} />
}

/** Passed in router state by "Create from this" in the Social Hub. */
interface Inspiration {
  title: string
  url: string | null
  source: string
}

function inspirationFrom(state: unknown): Inspiration | null {
  const value = (state as { inspiration?: Inspiration } | null)?.inspiration
  return value && typeof value.title === 'string' && typeof value.source === 'string' ? value : null
}

/** Passed in router state by "Use in new post" in AI Studio. */
interface AiDraft {
  text: string
  brandId: string
  title: string
}

function aiDraftFrom(state: unknown): AiDraft | null {
  const value = (state as { aiDraft?: AiDraft } | null)?.aiDraft
  return value && typeof value.text === 'string' && typeof value.brandId === 'string' ? value : null
}

function Composer({ item }: { item: ContentItem | null }) {
  const { t } = useTranslation()
  const location = useLocation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { active, can } = useWorkspace()
  const { brands, active: activeBrand } = useActiveBrand()
  const [draft, setDraft] = useState<Draft>(() => {
    if (item) return fromItem(item)
    const ai = aiDraftFrom(location.state)
    if (ai && brands.some((b) => b.id === ai.brandId)) {
      // An AI draft is a starting point: it still goes through review like any other draft.
      return {
        brandId: ai.brandId,
        title: ai.title.slice(0, 200),
        text: ai.text,
        media: [],
        destinations: {},
      }
    }
    // Keep attribution to where the idea came from.
    const idea = inspirationFrom(location.state)
    return {
      brandId: activeBrand?.id ?? brands[0]?.id ?? '',
      title: idea ? t('content.ideaTitle', { title: idea.title }).slice(0, 200) : '',
      text: idea
        ? `\n\n${t('content.inspiredBy', { source: idea.source, url: idea.url ?? '' }).trim()}`
        : '',
      media: [],
      destinations: {},
    }
  })
  const [dirty, setDirty] = useState(false)
  const [picking, setPicking] = useState(false)
  const accounts = useBrandAccounts(active.id, draft.brandId || null)
  const brand = brands.find((b) => b.id === draft.brandId)
  useDocumentTitle(item?.title || t('content.newTitle'))

  const editable = item ? item.permissions.edit : can('content.create')
  const update = (change: Partial<Draft>) => {
    setDraft((d) => ({ ...d, ...change }))
    setDirty(true)
  }

  const save = useMutation({
    mutationFn: async () => {
      const body = {
        title: draft.title,
        text: draft.text,
        media_asset_ids: draft.media.map((m) => m.id),
        destinations: Object.entries(draft.destinations).map(([social_account_id, override]) => ({
          social_account_id,
          text_override: override || null,
        })),
      }
      return item
        ? unwrap(
            await api.POST('/workspaces/{workspaceId}/content/{contentId}/versions', {
              params: { path: { workspaceId: active.id, contentId: item.id } },
              body: { ...body, base_version_id: item.current_version.id },
            }),
          ).data
        : unwrap(
            await api.POST('/workspaces/{workspaceId}/content', {
              params: { path: { workspaceId: active.id } },
              body: { ...body, brand_id: draft.brandId },
            }),
          ).data
    },
    onSuccess: async (saved) => {
      setDirty(false)
      queryClient.setQueryData(contentKeys.detail(active.id, saved.id), saved)
      await queryClient.invalidateQueries({ queryKey: contentKeys.all(active.id) })
      if (!item) await navigate(`/content/${saved.id}`, { replace: true })
    },
  })

  const conflict = save.error instanceof ApiError && save.error.code === 'content.version_conflict'
  const issuesFor = (accountId: string) =>
    item?.current_version.destinations.find((d) => d.social_account_id === accountId)?.issues ?? []
  const addMedia = (asset: MediaAsset) => {
    setPicking(false)
    if (!draft.media.some((m) => m.id === asset.id))
      update({
        media: [
          ...draft.media,
          { id: asset.id, filename: asset.filename, thumbnail: asset.urls.thumbnail },
        ],
      })
  }

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <nav aria-label={t('brands.breadcrumb')} className="mb-4">
        <Link
          to="/library?tab=posts"
          className="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
        >
          <ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />
          {t('content.posts')}
        </Link>
      </nav>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <h1 className="text-2xl font-semibold tracking-tight">
            {item ? item.title : t('content.newTitle')}
          </h1>
          {item && <ContentStatusBadge status={item.status} />}
        </div>
        {editable && (
          <div className="flex items-center gap-2">
            {dirty && <span className="text-sm text-warning">{t('brands.profile.unsaved')}</span>}
            <Button
              variant="primary"
              loading={save.isPending}
              unavailableReason={
                !draft.brandId
                  ? t('content.chooseBrand')
                  : !dirty
                    ? t('content.noChanges')
                    : undefined
              }
              hintAlign="end"
              onClick={() => save.mutate()}
            >
              {item ? t('content.saveVersion') : t('content.saveDraft')}
            </Button>
          </div>
        )}
      </div>

      {conflict && (
        <div className="mb-4">
          <FormAlert message={t('content.conflict')} />
        </div>
      )}
      {!conflict && (
        <div className="mb-4 empty:hidden">
          <FormAlert error={save.error} />
        </div>
      )}
      {item && ['approved', 'scheduled', 'in_review'].includes(item.status) && editable && (
        <div className="mb-4">
          <Notice>{t('content.editReopens')}</Notice>
        </div>
      )}
      {brands.length === 0 && (
        <div className="mb-4">
          <Notice tone="warning">{t('content.needBrand')}</Notice>
        </div>
      )}

      <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <fieldset disabled={!editable} className="flex min-w-0 flex-col gap-5">
          <Card title={t('content.sections.post')}>
            <div className="flex flex-col gap-4">
              <div className="grid gap-3 sm:grid-cols-2">
                <NativeSelect
                  label={t('content.brand')}
                  value={draft.brandId}
                  disabled={item !== null}
                  onChange={(e) => update({ brandId: e.target.value, destinations: {} })}
                  options={[
                    { value: '', label: t('content.chooseBrand') },
                    ...brands.map((b) => ({ value: b.id, label: b.name })),
                  ]}
                />
                <TextField
                  label={t('content.titleLabel')}
                  hint={t('content.titleHint')}
                  value={draft.title}
                  onChange={(e) => update({ title: e.target.value })}
                />
              </div>
              <TextArea
                label={t('content.text')}
                rows={6}
                value={draft.text}
                onChange={(e) => update({ text: e.target.value })}
                hint={t('content.characters', { count: draft.text.length })}
              />
              <div className="flex flex-col gap-2">
                <span className="text-sm font-medium">{t('content.images')}</span>
                <ul className="flex flex-wrap gap-2">
                  {draft.media.map((m) => (
                    <li key={m.id} className="relative">
                      {m.thumbnail ? (
                        <img
                          src={m.thumbnail}
                          alt={m.filename}
                          className="size-20 rounded-control border border-border object-cover"
                        />
                      ) : (
                        <span className="flex size-20 items-center justify-center rounded-control border border-border text-xs text-fg-muted">
                          {m.filename}
                        </span>
                      )}
                      {editable && (
                        <IconButton
                          size="sm"
                          className="absolute -end-2 -top-2 rounded-full bg-surface shadow-float"
                          label={t('content.removeImage', { name: m.filename })}
                          icon={<X aria-hidden className="size-3" />}
                          onClick={() =>
                            update({ media: draft.media.filter((x) => x.id !== m.id) })
                          }
                        />
                      )}
                    </li>
                  ))}
                </ul>
                {editable && (
                  <div>
                    <Button
                      size="sm"
                      icon={<ImagePlus aria-hidden className="size-4" />}
                      onClick={() => setPicking(true)}
                    >
                      {t('content.addImage')}
                    </Button>
                  </div>
                )}
              </div>
            </div>
          </Card>

          <Card title={t('content.sections.destinations')}>
            {!draft.brandId && (
              <p className="text-sm text-fg-muted">{t('content.chooseBrandFirst')}</p>
            )}
            {draft.brandId && accounts.isSuccess && accounts.data.length === 0 && (
              <p className="text-sm text-fg-muted">
                {t('content.noAccounts', { brand: brand?.name ?? '' })}{' '}
                <Link
                  className="font-medium text-accent hover:underline"
                  to="/settings?tab=connections"
                >
                  {t('content.connectAccount')}
                </Link>
              </p>
            )}
            <ul className="flex flex-col gap-4">
              {accounts.data?.map((account) => {
                const selected = account.id in draft.destinations
                const issues = selected ? issuesFor(account.id) : []
                const preview = (draft.destinations[account.id] || draft.text).trim()
                return (
                  <li
                    key={account.id}
                    className="flex flex-col gap-3 rounded-control border border-border p-3"
                  >
                    <label className="flex items-center gap-2 text-sm font-medium">
                      <input
                        type="checkbox"
                        className="size-4 accent-(--accent)"
                        checked={selected}
                        onChange={(e) => {
                          const next = { ...draft.destinations }
                          if (e.target.checked) next[account.id] = ''
                          else delete next[account.id]
                          update({ destinations: next })
                        }}
                      />
                      {account.display_name}
                      <span className="font-normal text-fg-muted">
                        ·{' '}
                        {account.provider === 'test_network'
                          ? t('connections.testBadge')
                          : account.provider}
                      </span>
                    </label>
                    {selected && (
                      <>
                        <TextArea
                          label={t('content.override', { name: account.display_name })}
                          hint={t('content.overrideHint')}
                          rows={2}
                          value={draft.destinations[account.id] ?? ''}
                          onChange={(e) =>
                            update({
                              destinations: { ...draft.destinations, [account.id]: e.target.value },
                            })
                          }
                        />
                        <div className="rounded-control bg-surface-muted p-3 text-sm">
                          <p className="mb-1 text-xs font-medium text-fg-muted">
                            {t('content.preview')}
                          </p>
                          <p className="whitespace-pre-wrap">
                            {preview || (
                              <span className="text-fg-muted">{t('content.emptyPreview')}</span>
                            )}
                          </p>
                          {draft.media.length > 0 && (
                            <p className="mt-1 text-xs text-fg-muted">
                              {t('content.previewImages', { count: draft.media.length })}
                            </p>
                          )}
                        </div>
                        {!dirty && issues.length > 0 && (
                          <ul className="flex flex-col gap-1">
                            {issues.map((issue) => (
                              <li
                                key={issue.code + issue.message}
                                className="flex items-start gap-1.5 text-sm text-danger"
                              >
                                <CircleAlert aria-hidden className="mt-0.5 size-4 shrink-0" />
                                {issue.message}
                              </li>
                            ))}
                          </ul>
                        )}
                      </>
                    )}
                  </li>
                )
              })}
            </ul>
            {dirty && item && (
              <p className="mt-3 text-xs text-fg-muted">{t('content.checksAfterSave')}</p>
            )}
          </Card>
        </fieldset>

        {item ? (
          <aside aria-label={t('content.workflow')} className="flex flex-col gap-5">
            <ReviewPanel item={item} dirty={dirty} />
            <PublishingPanel item={item} defaultTimezone={brand?.timezone ?? active.timezone} />
            <CommentsPanel contentId={item.id} />
            <Card title={t('content.history')}>
              <ol className="flex flex-col gap-2 text-sm">
                {item.versions.map((v) => (
                  <li key={v.id}>
                    <span className="font-medium">
                      {t('brands.history.version', { version: v.version_number })}
                    </span>
                    <span className="text-fg-muted"> · {v.created_by ?? '—'}</span>
                    {v.change_summary && <p className="text-fg-muted">{v.change_summary}</p>}
                  </li>
                ))}
              </ol>
            </Card>
          </aside>
        ) : (
          <aside className="text-sm text-fg-muted">{t('content.newHelp')}</aside>
        )}
      </div>
      <MediaPickerDialog
        open={picking}
        onOpenChange={setPicking}
        title={t('content.addImage')}
        onPick={addMedia}
      />
    </div>
  )
}
