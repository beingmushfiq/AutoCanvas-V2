import { Newspaper, Rss, SlidersHorizontal } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FilterMenu } from '../../components/ui/FilterMenu.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { SearchInput } from '../../components/ui/SearchInput.tsx'
import { Toolbar } from '../../components/ui/Toolbar.tsx'
import { ApiError } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { ExplanationDialog } from './ExplanationDialog.tsx'
import { FeedCard } from './FeedCard.tsx'
import { useFeed, type FeedFilters, type FeedItem, type FeedMode } from './feedApi.ts'
import { PreferencesDialog } from './PreferencesDialog.tsx'
import { SavedViewsMenu } from './SavedViewsMenu.tsx'
import { SourcesDialog } from './SourcesDialog.tsx'

const MODES: FeedMode[] = ['for_you', 'connected', 'following', 'saved']

/** Social Hub: the default landing page (Design.md §4.2). */
export function SocialHubPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.socialHub.label'))
  const { active, can } = useWorkspace()
  const { active: brand } = useActiveBrand()
  const [params, setParams] = useSearchParams()
  const [explaining, setExplaining] = useState<FeedItem | null>(null)
  const [sourcesOpen, setSourcesOpen] = useState(params.get('sources') === '1')
  const [prefsOpen, setPrefsOpen] = useState(false)

  const mode = (MODES as string[]).includes(params.get('mode') ?? '')
    ? (params.get('mode') as FeedMode)
    : 'for_you'
  const since = params.get('since')
  const format = params.get('format')
  const filters: FeedFilters = {
    mode,
    q: params.get('q') || undefined,
    brand_id: brand?.id,
    since_days:
      since === '1' || since === '7' || since === '30' ? (Number(since) as 1 | 7 | 30) : undefined,
    format: format === 'post' || format === 'article' ? format : undefined,
  }
  const feed = useFeed(active.id, filters)
  const update = (changes: Record<string, string | null>) => {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries(changes)) {
      if (v) next.set(k, v)
      else next.delete(k)
    }
    setParams(next, { replace: true })
  }

  const applyView = (savedFilters: Record<string, unknown>) => {
    const next = new URLSearchParams()
    const nextMode = typeof savedFilters.mode === 'string' ? savedFilters.mode : null
    const nextQ = typeof savedFilters.q === 'string' ? savedFilters.q : ''
    const nextSince =
      savedFilters.since_days === 1 ||
      savedFilters.since_days === 7 ||
      savedFilters.since_days === 30
        ? String(savedFilters.since_days)
        : null
    const nextFormat = typeof savedFilters.format === 'string' ? savedFilters.format : null
    if (nextMode && nextMode !== 'for_you') next.set('mode', nextMode)
    if (nextQ) next.set('q', nextQ)
    if (nextSince) next.set('since', nextSince)
    if (nextFormat) next.set('format', nextFormat)
    setParams(next, { replace: true })
  }

  const items = feed.data?.pages.flatMap((p) => p.data) ?? []
  const coverage = feed.data?.pages[0]?.meta.coverage

  const list = feed.isPending ? (
    <LoadingState />
  ) : feed.isError ? (
    <ErrorState
      requestId={feed.error instanceof ApiError ? feed.error.requestId : undefined}
      onRetry={() => void feed.refetch()}
    />
  ) : items.length === 0 ? (
    coverage?.sources === 0 ? (
      <EmptyState
        icon={Rss}
        title={t('feed.empty.noSourcesTitle')}
        body={t('feed.empty.noSourcesBody')}
        action={
          <>
            {can('brand.manage') && (
              <Button size="sm" variant="primary" onClick={() => setSourcesOpen(true)}>
                {t('feed.sources.followFeed')}
              </Button>
            )}
            {can('connection.manage') && (
              <Button asChild size="sm">
                <Link to="/settings?tab=connections">{t('feed.empty.connect')}</Link>
              </Button>
            )}
          </>
        }
      />
    ) : (
      <EmptyState
        icon={Newspaper}
        title={t(`feed.empty.${mode}Title`)}
        body={filters.q ? t('feed.empty.search', { q: filters.q }) : t(`feed.empty.${mode}Body`)}
        action={
          filters.q || filters.since_days || filters.format ? (
            <Button size="sm" onClick={() => update({ q: null, since: null, format: null })}>
              {t('feed.clearFilters')}
            </Button>
          ) : undefined
        }
      />
    )
  ) : (
    <div className="flex flex-col gap-2">
      {items.map((item) => (
        <FeedCard key={item.id} item={item} onExplain={setExplaining} />
      ))}
      {feed.hasNextPage && (
        <div className="flex justify-center">
          <Button loading={feed.isFetchingNextPage} onClick={() => void feed.fetchNextPage()}>
            {t('feed.loadMore')}
          </Button>
        </div>
      )}
    </div>
  )

  const toolbar = (
    <Toolbar
      label={t('feed.filtersLabel')}
      end={<SavedViewsMenu filters={filters} onApply={applyView} />}
    >
      <SearchInput
        label={t('feed.search')}
        clearLabel={t('feed.clearSearch')}
        value={filters.q ?? ''}
        onCommit={(q) => update({ q: q || null })}
      />
      <FilterMenu
        label={t('feed.since')}
        value={since ?? ''}
        onChange={(value) => update({ since: value || null })}
        options={[
          { value: '', label: t('feed.anyTime') },
          { value: '1', label: t('feed.lastDay') },
          { value: '7', label: t('feed.lastWeek') },
          { value: '30', label: t('feed.lastMonth') },
        ]}
      />
      <FilterMenu
        label={t('feed.format')}
        value={format ?? ''}
        onChange={(value) => update({ format: value || null })}
        options={[
          { value: '', label: t('feed.anyFormat') },
          { value: 'post', label: t('feed.formats.post') },
          { value: 'article', label: t('feed.formats.article') },
        ]}
      />
    </Toolbar>
  )

  return (
    <div className="page-frame page-frame-narrow">
      <PageHeader
        title={t('nav.modules.socialHub.label')}
        description={[
          brand ? t('feed.descriptionBrand', { brand: brand.name }) : t('feed.description'),
          coverage && coverage.sources > 0
            ? t('feed.coverage', {
                count: coverage.sources,
                connected: coverage.connected,
                followed: coverage.followed,
              })
            : '',
        ]
          .filter(Boolean)
          .join(' ')}
        actions={
          <>
            <Button
              size="sm"
              variant="ghost"
              icon={<SlidersHorizontal aria-hidden className="size-4" />}
              onClick={() => setPrefsOpen(true)}
            >
              {t('feed.prefs.button')}
            </Button>
            <Button
              size="sm"
              icon={<Rss aria-hidden className="size-4" />}
              onClick={() => setSourcesOpen(true)}
            >
              {t('feed.sources.button')}
            </Button>
          </>
        }
      />

      {coverage && coverage.failing > 0 && (
        <div className="mb-4">
          <Notice tone="warning">
            {t('feed.failing', { count: coverage.failing })}{' '}
            <button
              type="button"
              className="font-medium underline"
              onClick={() => setSourcesOpen(true)}
            >
              {t('feed.sources.review')}
            </button>
          </Notice>
        </div>
      )}

      <Tabs
        label={t('nav.modules.socialHub.label')}
        value={mode}
        onValueChange={(next) => update({ mode: next === 'for_you' ? null : next })}
        tabs={MODES.map((m) => ({
          value: m,
          label: t(`feed.modes.${m}`),
          content:
            m === mode ? (
              <>
                {toolbar}
                {list}
              </>
            ) : null,
        }))}
      />

      <ExplanationDialog item={explaining} onClose={() => setExplaining(null)} />
      <SourcesDialog open={sourcesOpen} onOpenChange={setSourcesOpen} />
      <PreferencesDialog open={prefsOpen} onOpenChange={setPrefsOpen} />
    </div>
  )
}
