import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { contentKeys } from '../content/contentApi.ts'
import { DestinationStatusBadge } from '../content/ContentStatusBadge.tsx'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import type { components } from '@autocanvas/api-client'
import { CalendarDays } from 'lucide-react'

type Entry = components['schemas']['CalendarEntry']
type View = 'month' | 'week' | 'list'

const startOfDay = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate())
const addDays = (d: Date, n: number) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n)
const dayKey = (d: Date) => `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`

/** Visible days for a view, in the viewer's own time zone; weeks start on Monday. */
function range(view: View, anchor: Date): { from: Date; to: Date; days: Date[] } {
  if (view === 'month') {
    const first = new Date(anchor.getFullYear(), anchor.getMonth(), 1)
    const start = addDays(first, -((first.getDay() + 6) % 7))
    const days = Array.from({ length: 42 }, (_, i) => addDays(start, i))
    return { from: start, to: addDays(start, 42), days }
  }
  const start = addDays(startOfDay(anchor), -((anchor.getDay() + 6) % 7))
  const length = view === 'week' ? 7 : 28
  return {
    from: start,
    to: addDays(start, length),
    days: Array.from({ length }, (_, i) => addDays(start, i)),
  }
}

const viewerZone = new Intl.DateTimeFormat().resolvedOptions().timeZone
const when = (e: Entry) => new Date(e.published_at ?? e.scheduled_at)

export function CalendarPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.calendar.label'))
  const { active, can } = useWorkspace()
  const { active: brand } = useActiveBrand()
  const [view, setView] = useState<View>('month')
  const [todayDate] = useState(() => startOfDay(new Date()))
  const [anchor, setAnchor] = useState(todayDate)
  const { from, to, days } = range(view, anchor)
  const query = useQuery({
    queryKey: contentKeys.calendar(
      active.id,
      from.toISOString(),
      to.toISOString(),
      brand?.id ?? null,
    ),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/calendar', {
          params: {
            path: { workspaceId: active.id },
            query: { from: from.toISOString(), to: to.toISOString(), brand_id: brand?.id },
          },
        }),
      ).data,
  })

  const byDay = new Map<string, Entry[]>()
  for (const e of query.data ?? []) {
    const key = dayKey(when(e))
    byDay.set(key, [...(byDay.get(key) ?? []), e])
  }
  const step = (dir: 1 | -1) =>
    setAnchor((a) =>
      view === 'month'
        ? new Date(a.getFullYear(), a.getMonth() + dir, 1)
        : addDays(a, dir * (view === 'week' ? 7 : 28)),
    )
  const heading =
    view === 'month'
      ? anchor.toLocaleDateString(i18n.language, { month: 'long', year: 'numeric' })
      : `${from.toLocaleDateString(i18n.language, { day: 'numeric', month: 'short' })} – ${addDays(to, -1).toLocaleDateString(i18n.language, { day: 'numeric', month: 'short', year: 'numeric' })}`
  const time = (e: Entry) =>
    when(e).toLocaleTimeString(i18n.language, { hour: '2-digit', minute: '2-digit' })
  const today = dayKey(todayDate)

  const entryLink = (e: Entry, compact: boolean) => (
    <Link
      key={e.destination_id}
      to={`/content/${e.content_id}`}
      className={cn(
        'block rounded-control hover:bg-surface-muted',
        compact
          ? 'px-1 py-0.5 text-xs'
          : 'flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm',
      )}
    >
      {compact ? (
        <span className="block truncate">
          <span className="tabular text-fg-muted">{time(e)}</span> {e.title}
        </span>
      ) : (
        <>
          <span className="min-w-0">
            <span className="tabular text-fg-muted">{time(e)}</span>{' '}
            <span className="font-medium">{e.title}</span>{' '}
            <span className="text-fg-muted">· {e.account_name}</span>
          </span>
          <DestinationStatusBadge status={e.status} />
        </>
      )}
    </Link>
  )

  const grid = (
    <div className="overflow-x-auto">
      <div className="grid min-w-[42rem] grid-cols-7 border-s border-t border-border">
        {days.slice(0, 7).map((d) => (
          <div
            key={`h${d.getDay()}`}
            className="border-e border-b border-border px-2 py-1 text-xs font-medium text-fg-muted"
          >
            {d.toLocaleDateString(i18n.language, { weekday: 'short' })}
          </div>
        ))}
        {days.map((d) => {
          const entries = byDay.get(dayKey(d)) ?? []
          const outside = view === 'month' && d.getMonth() !== anchor.getMonth()
          return (
            <div
              key={dayKey(d)}
              className={cn(
                'flex flex-col gap-0.5 border-e border-b border-border p-1',
                view === 'week' ? 'min-h-48' : 'min-h-24',
                outside && 'bg-surface-muted/60',
              )}
            >
              <span
                className={cn(
                  'inline-flex size-6 items-center justify-center rounded-full font-mono text-[11px] tabular',
                  dayKey(d) === today
                    ? 'bg-accent-anchor font-semibold text-white dark:text-[#0b0f17]'
                    : outside
                      ? 'text-fg-muted/70'
                      : 'text-fg',
                )}
              >
                {d.getDate()}
              </span>
              {entries.slice(0, view === 'week' ? 12 : 3).map((e) => entryLink(e, true))}
              {view === 'month' && entries.length > 3 && (
                <span className="px-1 text-xs text-fg-muted">
                  {t('calendar.more', { count: entries.length - 3 })}
                </span>
              )}
            </div>
          )
        })}
      </div>
    </div>
  )

  const list = days.some((d) => byDay.has(dayKey(d))) ? (
    <ol className="flex flex-col gap-4">
      {days
        .filter((d) => byDay.has(dayKey(d)))
        .map((d) => (
          <li key={dayKey(d)}>
            <h3 className="mb-1 text-sm font-semibold">
              {d.toLocaleDateString(i18n.language, {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
              })}
            </h3>
            <div className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
              {byDay.get(dayKey(d))?.map((e) => entryLink(e, false))}
            </div>
          </li>
        ))}
    </ol>
  ) : (
    <EmptyState
      icon={CalendarDays}
      headingLevel={3}
      title={t('calendar.emptyTitle')}
      body={t('calendar.emptyBody')}
    />
  )

  const body = query.isPending ? (
    <LoadingState />
  ) : query.isError ? (
    <ErrorState
      requestId={query.error instanceof ApiError ? query.error.requestId : undefined}
      onRetry={() => void query.refetch()}
    />
  ) : view === 'list' ? (
    list
  ) : (
    grid
  )

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('nav.modules.calendar.label')}
        description={t('calendar.description')}
        actions={
          can('content.create') ? (
            <Button asChild variant="primary">
              <Link to="/content/new">{t('content.create')}</Link>
            </Button>
          ) : undefined
        }
      />
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <IconButton
          label={t('calendar.previous')}
          icon={<ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />}
          onClick={() => step(-1)}
        />
        <IconButton
          label={t('calendar.next')}
          icon={<ChevronRight aria-hidden className="size-4 rtl:-scale-x-100" />}
          onClick={() => step(1)}
        />
        <Button size="sm" variant="ghost" onClick={() => setAnchor(startOfDay(new Date()))}>
          {t('calendar.today')}
        </Button>
        <h2 aria-live="polite" className="text-lg font-semibold">
          {heading}
        </h2>
      </div>
      <Tabs
        label={t('calendar.views')}
        value={view}
        onValueChange={(v) => setView(v as View)}
        tabs={(['month', 'week', 'list'] as const).map((v) => ({
          value: v,
          label: t(`calendar.view.${v}`),
          content: view === v ? body : null,
        }))}
      />
      <p className="mt-3 text-xs text-fg-muted">{t('calendar.zoneNote', { zone: viewerZone })}</p>
    </div>
  )
}
