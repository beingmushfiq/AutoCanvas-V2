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
import { SegmentedControl } from '../../components/ui/SegmentedControl.tsx'
import { Toolbar } from '../../components/ui/Toolbar.tsx'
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

/** One post at one time, however many accounts it goes to. */
interface Slot {
  key: string
  contentId: string
  title: string
  at: Date
  accounts: string[]
  status: Entry['status']
}

// The status a post shows when its accounts differ: the one that needs attention first.
const STATUS_ORDER: Entry['status'][] = [
  'failed',
  'needs_reauthorization',
  'unknown_outcome',
  'publishing',
  'provider_processing',
  'scheduled',
  'published',
  'cancelled',
]
const DOT: Record<Entry['status'], string> = {
  failed: 'bg-danger',
  needs_reauthorization: 'bg-warning',
  unknown_outcome: 'bg-warning',
  publishing: 'bg-info',
  provider_processing: 'bg-info',
  scheduled: 'bg-fg-subtle',
  published: 'bg-success',
  cancelled: 'bg-border-strong',
}

function toSlots(entries: Entry[]): Slot[] {
  const slots = new Map<string, Slot>()
  for (const e of entries) {
    const at = when(e)
    const key = `${e.content_id}:${Math.floor(at.getTime() / 60000)}`
    const slot = slots.get(key)
    if (!slot) {
      slots.set(key, {
        key,
        contentId: e.content_id,
        title: e.title,
        at,
        accounts: [e.account_name],
        status: e.status,
      })
      continue
    }
    slot.accounts.push(e.account_name)
    if (STATUS_ORDER.indexOf(e.status) < STATUS_ORDER.indexOf(slot.status)) slot.status = e.status
  }
  return [...slots.values()].sort((a, b) => a.at.getTime() - b.at.getTime())
}

export function CalendarPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.calendar.label'))
  const { active, can } = useWorkspace()
  const { active: brand } = useActiveBrand()
  // Phones open on the list: a seven-column month doesn't fit a 375px screen.
  const [view, setView] = useState<View>(() =>
    window.matchMedia('(min-width: 768px)').matches ? 'month' : 'list',
  )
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

  const byDay = new Map<string, Slot[]>()
  for (const slot of toSlots(query.data ?? [])) {
    const key = dayKey(slot.at)
    byDay.set(key, [...(byDay.get(key) ?? []), slot])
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
  const time = (slot: Slot) =>
    slot.at.toLocaleTimeString(i18n.language, { hour: 'numeric', minute: '2-digit' })
  const accountsLabel = (slot: Slot) =>
    slot.accounts.length === 1
      ? (slot.accounts[0] ?? '')
      : t('calendar.accounts', { count: slot.accounts.length })
  const today = dayKey(todayDate)

  const entryLink = (slot: Slot, compact: boolean) => {
    const status = t(`content.destinationStatus.${slot.status}`)
    return compact ? (
      <Link
        key={slot.key}
        to={`/content/${slot.contentId}`}
        title={`${slot.title} · ${accountsLabel(slot)} · ${status}`}
        className="flex items-center gap-1.5 rounded-[4px] px-1 py-0.5 text-xs hover:bg-surface-muted"
      >
        <span aria-hidden className={cn('size-1.5 shrink-0 rounded-full', DOT[slot.status])} />
        <span className="shrink-0 text-fg-subtle tabular">{time(slot)}</span>
        <span className="truncate text-fg">{slot.title}</span>
        <span className="sr-only">
          · {accountsLabel(slot)} · {status}
        </span>
      </Link>
    ) : (
      <Link
        key={slot.key}
        to={`/content/${slot.contentId}`}
        className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-[13px] hover:bg-surface-muted"
      >
        <span className="w-[4.5rem] shrink-0 whitespace-nowrap text-fg-subtle tabular">
          {time(slot)}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block truncate font-medium text-fg">{slot.title}</span>
          <span className="block truncate text-xs text-fg-subtle">{slot.accounts.join(', ')}</span>
        </span>
        <DestinationStatusBadge status={slot.status} />
      </Link>
    )
  }

  const grid = (
    <div className="overflow-x-auto">
      <div className="grid min-w-[42rem] grid-cols-7 overflow-hidden rounded-card border-s border-t border-border bg-surface">
        {days.slice(0, 7).map((d) => (
          <div
            key={`h${d.getDay()}`}
            className="border-e border-b border-border bg-canvas px-2 py-1.5 text-xs font-medium text-fg-subtle"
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
                'flex min-w-0 flex-col gap-px border-e border-b border-border p-1',
                view === 'week' ? 'min-h-56' : 'min-h-24',
                outside && 'bg-canvas',
              )}
            >
              <span
                className={cn(
                  'mb-0.5 inline-flex size-6 items-center justify-center rounded-full text-xs tabular',
                  dayKey(d) === today
                    ? 'bg-accent-anchor font-semibold text-white dark:text-[#0b0f17]'
                    : outside
                      ? 'text-fg-subtle'
                      : 'text-fg-muted',
                )}
              >
                {d.getDate()}
              </span>
              {entries.slice(0, view === 'week' ? 12 : 3).map((e) => entryLink(e, true))}
              {view === 'month' && entries.length > 3 && (
                <span className="px-1 text-xs text-fg-subtle">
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
            <h3 className="mb-1.5 text-[13px] font-semibold text-fg">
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
    <LoadingState rows={6} />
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
    <div className="page-frame">
      <PageHeader
        title={t('nav.modules.calendar.label')}
        description={t('calendar.description')}
        actions={
          can('content.create') ? (
            <Button asChild variant="primary" size="sm">
              <Link to="/content/new">{t('content.create')}</Link>
            </Button>
          ) : undefined
        }
      />
      <Toolbar
        label={t('calendar.views')}
        end={
          <SegmentedControl<View>
            label={t('calendar.views')}
            value={view}
            onChange={setView}
            options={(['month', 'week', 'list'] as const).map((v) => ({
              value: v,
              label: t(`calendar.view.${v}`),
            }))}
          />
        }
      >
        <div className="flex items-center">
          <IconButton
            size="sm"
            label={t('calendar.previous')}
            icon={<ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />}
            onClick={() => step(-1)}
          />
          <IconButton
            size="sm"
            label={t('calendar.next')}
            icon={<ChevronRight aria-hidden className="size-4 rtl:-scale-x-100" />}
            onClick={() => step(1)}
          />
        </div>
        <Button size="sm" onClick={() => setAnchor(startOfDay(new Date()))}>
          {t('calendar.today')}
        </Button>
        <h2 aria-live="polite" className="ms-1 text-[15px] font-semibold text-fg">
          {heading}
        </h2>
      </Toolbar>
      {body}
      <p className="mt-3 text-xs text-fg-subtle">{t('calendar.zoneNote', { zone: viewerZone })}</p>
    </div>
  )
}
