import { Bookmark, BookmarkCheck, ExternalLink, MoreHorizontal, PenSquare } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { Menu } from '../../components/ui/Menu.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useFeedAction, type FeedbackType, type FeedItem } from './feedApi.ts'

function relative(iso: string, locale: string): string {
  const minutes = Math.round((new Date(iso).getTime() - Date.now()) / 60000)
  const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' })
  if (Math.abs(minutes) < 60) return rtf.format(minutes, 'minute')
  if (Math.abs(minutes) < 60 * 24) return rtf.format(Math.round(minutes / 60), 'hour')
  return rtf.format(Math.round(minutes / 1440), 'day')
}

/** Feed card (Design.md §4.2): source, creator, time, text, labelled metrics, actions. */
export function FeedCard({
  item,
  onExplain,
}: {
  item: FeedItem
  onExplain: (item: FeedItem) => void
}) {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const { active } = useWorkspace()
  const { notify } = useToast()
  const action = useFeedAction(active.id)
  const path = { params: { path: { workspaceId: active.id, feedItemId: item.id } } }
  const can = (a: FeedItem['available_actions'][number]) => item.available_actions.includes(a)
  const headline = item.title ?? item.text_excerpt?.slice(0, 80) ?? t('feed.untitled')

  const feedback = (type: FeedbackType) =>
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/feed/{feedItemId}/feedback', {
            ...path,
            body: { type },
          }),
        ),
      {
        onSuccess: () => notify({ title: t(`feed.feedbackDone.${type}`), tone: 'success' }),
        onError: () => notify({ title: t('feed.actionFailed'), tone: 'danger' }),
      },
    )
  const toggleSave = () =>
    action.mutate(
      async () =>
        unwrap(
          item.saved
            ? await api.DELETE('/workspaces/{workspaceId}/feed/{feedItemId}/save', path)
            : await api.POST('/workspaces/{workspaceId}/feed/{feedItemId}/save', path),
        ),
      { onError: () => notify({ title: t('feed.actionFailed'), tone: 'danger' }) },
    )

  return (
    <article
      aria-labelledby={`feed-${item.id}`}
      className="flex flex-col gap-3 rounded-card border border-border bg-surface p-4"
    >
      <header className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
        <span className="font-medium">{item.source.title}</span>
        <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs text-fg-muted">
          {item.source.kind === 'rss' ? t('feed.kind.rss') : t('feed.kind.connected')}
        </span>
        {item.is_simulated && (
          <span className="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">
            {t('feed.simulated')}
          </span>
        )}
        {item.author_name && item.author_name !== item.source.title && (
          <span className="text-fg-muted">· {item.author_name}</span>
        )}
        <span className="text-fg-muted">
          ·{' '}
          <time
            dateTime={item.published_at ?? item.collected_at}
            title={new Date(item.published_at ?? item.collected_at).toLocaleString(i18n.language)}
          >
            {relative(item.published_at ?? item.collected_at, i18n.language)}
          </time>
        </span>
      </header>

      <div className="flex flex-col gap-1">
        <h2 id={`feed-${item.id}`} className="text-base font-semibold">
          {headline}
        </h2>
        {item.text_excerpt && item.title && (
          <p className="text-sm text-fg-muted">{item.text_excerpt}</p>
        )}
        {item.text_excerpt && !item.title && item.text_excerpt.length > 80 && (
          <p className="text-sm text-fg-muted">{item.text_excerpt}</p>
        )}
      </div>

      {item.topics.length > 0 && (
        <ul aria-label={t('feed.topics')} className="flex flex-wrap gap-1.5">
          {item.topics.map((topic) => (
            <li
              key={topic}
              className="rounded-full border border-border px-2 py-0.5 text-xs text-fg-muted"
            >
              #{topic}
            </li>
          ))}
        </ul>
      )}

      {item.metrics.length > 0 && (
        <p className="text-xs text-fg-muted tabular">
          {item.metrics.map((m) => `${m.value.toLocaleString(i18n.language)} ${m.key}`).join(' · ')}
          {' — '}
          {t('feed.metricsNote', {
            time: relative(item.metrics[0]?.captured_at ?? item.collected_at, i18n.language),
          })}
        </p>
      )}

      <footer className="flex flex-wrap items-center gap-2">
        {item.canonical_url && (
          <Button asChild size="sm" variant="ghost">
            <a href={item.canonical_url} target="_blank" rel="noopener noreferrer">
              <ExternalLink aria-hidden className="size-4" />
              {t('feed.openOriginal')}
            </a>
          </Button>
        )}
        {can('save') && (
          <Button
            size="sm"
            variant="ghost"
            aria-pressed={item.saved}
            icon={
              item.saved ? (
                <BookmarkCheck aria-hidden className="size-4" />
              ) : (
                <Bookmark aria-hidden className="size-4" />
              )
            }
            onClick={toggleSave}
          >
            {item.saved ? t('feed.saved') : t('feed.save')}
          </Button>
        )}
        {can('create_from') && (
          <Button
            size="sm"
            variant="ghost"
            icon={<PenSquare aria-hidden className="size-4" />}
            onClick={() =>
              void navigate('/content/new', {
                state: {
                  inspiration: {
                    title: headline,
                    url: item.canonical_url,
                    source: item.source.title,
                  },
                },
              })
            }
          >
            {t('feed.createFrom')}
          </Button>
        )}
        <Button size="sm" variant="ghost" onClick={() => onExplain(item)}>
          {t('feed.why')}
        </Button>
        <div className="ms-auto">
          <Menu
            label={t('feed.moreActions', { title: headline })}
            trigger={
              <IconButton
                size="sm"
                label={t('feed.moreActions', { title: headline })}
                icon={<MoreHorizontal aria-hidden className="size-4" />}
              />
            }
            items={[
              {
                id: 'more',
                label: t('feed.feedback.more_like_this'),
                onSelect: () => feedback('more_like_this'),
                disabled: item.my_feedback.includes('more_like_this'),
              },
              {
                id: 'not',
                label: t('feed.feedback.not_relevant'),
                onSelect: () => feedback('not_relevant'),
              },
              { id: 'hide', label: t('feed.feedback.hide'), onSelect: () => feedback('hide') },
            ]}
          />
        </div>
      </footer>
    </article>
  )
}
