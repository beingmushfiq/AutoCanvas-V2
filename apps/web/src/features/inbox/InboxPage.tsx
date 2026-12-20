import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, Inbox, Sparkles } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { aiKeys, useAiProviders } from '../ai/aiApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { inboxKeys, usePeople, type Conversation } from './inboxApi.ts'

const STATUSES = ['open', 'done', 'all'] as const
type Status = (typeof STATUSES)[number]

/** Social Inbox (Design.md §4.8): AI may suggest; only a person sends. */
export function InboxPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.inbox.label'))
  const { active } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const status = (STATUSES as readonly string[]).includes(params.get('status') ?? '')
    ? (params.get('status') as Status)
    : 'open'
  const assigned =
    params.get('assigned') === 'me' || params.get('assigned') === 'unassigned'
      ? (params.get('assigned') as string)
      : 'all'
  const selectedId = params.get('conversation')
  const set = (k: string, v: string | null) => {
    const next = new URLSearchParams(params)
    if (v) next.set(k, v)
    else next.delete(k)
    setParams(next, { replace: true })
  }

  const list = useQuery({
    queryKey: inboxKeys.list(active.id, status, assigned),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/inbox', {
          params: {
            path: { workspaceId: active.id },
            query: { status, assigned: assigned as 'all' },
          },
        }),
      ),
    refetchInterval: 30_000,
  })
  const sources = useQuery({
    queryKey: inboxKeys.sources(active.id),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/inbox/sources', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  const blocked = sources.data?.filter((s) => !s.available) ?? []
  const items = list.data?.data ?? []
  const current = selectedId ?? items[0]?.id ?? null

  const listView = list.isPending ? (
    <LoadingState />
  ) : list.isError ? (
    <ErrorState
      requestId={list.error instanceof ApiError ? list.error.requestId : undefined}
      onRetry={() => void list.refetch()}
    />
  ) : items.length === 0 ? (
    <EmptyState
      icon={Inbox}
      headingLevel={3}
      title={t('inbox.emptyTitle')}
      body={t('inbox.emptyBody')}
    />
  ) : (
    <ul className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
      {items.map((c) => (
        <li key={c.id}>
          <button
            type="button"
            onClick={() => set('conversation', c.id)}
            aria-current={c.id === current ? 'true' : undefined}
            className={cn(
              'flex w-full flex-col gap-0.5 px-3 py-2.5 text-start hover:bg-surface-muted',
              c.id === current && 'bg-accent/8',
            )}
          >
            <span className="flex items-center justify-between gap-2 text-sm">
              <span className={cn('truncate', c.unread ? 'font-semibold' : 'font-medium')}>
                {c.unread && <span className="sr-only">{t('notifications.unread')}: </span>}
                {c.author_name}
              </span>
              <time className="shrink-0 text-xs text-fg-muted" dateTime={c.last_message_at}>
                {new Date(c.last_message_at).toLocaleString(i18n.language, {
                  dateStyle: 'short',
                  timeStyle: 'short',
                })}
              </time>
            </span>
            <span className="truncate text-sm text-fg-muted">{c.preview}</span>
            <span className="text-xs text-fg-muted">
              {c.account.name}
              {c.assigned_to && ` · ${t('inbox.assignedTo', { name: c.assigned_to.name })}`}
            </span>
          </button>
        </li>
      ))}
    </ul>
  )

  return (
    <div className="mx-auto w-full max-w-7xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader title={t('nav.modules.inbox.label')} description={t('inbox.description')} />
      {blocked.length > 0 && (
        <div className="mb-4">
          <Notice tone="warning">
            {blocked.map((b) => (
              <span key={b.account_id} className="block">
                {t('inbox.sourceBlocked', { account: b.account_name, reason: b.reason ?? '' })}
              </span>
            ))}
          </Notice>
        </div>
      )}
      <div className="grid gap-5 lg:grid-cols-[22rem_minmax(0,1fr)]">
        <div className="flex min-w-0 flex-col gap-3">
          <NativeSelect
            label={t('inbox.show')}
            value={assigned}
            onChange={(e) => set('assigned', e.target.value === 'all' ? null : e.target.value)}
            options={(['all', 'me', 'unassigned'] as const).map((a) => ({
              value: a,
              label: t(`inbox.assigned.${a}`),
            }))}
          />
          <Tabs
            label={t('inbox.status')}
            value={status}
            onValueChange={(v) => set('status', v === 'open' ? null : v)}
            tabs={STATUSES.map((s) => ({
              value: s,
              label: t(`inbox.statusTab.${s}`),
              content: s === status ? listView : null,
            }))}
          />
        </div>
        <div className="min-w-0">
          {current ? (
            <ConversationView
              key={current}
              id={current}
              onSent={() => set('conversation', current)}
            />
          ) : null}
        </div>
      </div>
    </div>
  )
}

function ConversationView({ id, onSent }: { id: string; onSent: () => void }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const people = usePeople(active.id)
  const providers = useAiProviders(active.id, can('content.create'))
  const savedReplies = useQuery({
    queryKey: ['workspaces', active.id, 'inbox', 'saved-replies'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/inbox/saved-replies', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  const canModerate = can('inbox.moderate')
  const path = { params: { path: { workspaceId: active.id, conversationId: id } } }
  const conversation = useQuery({
    queryKey: inboxKeys.detail(active.id, id),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/inbox/{conversationId}', path)).data,
  })
  const [text, setText] = useState<string | null>(null)
  const [suggestionJob, setSuggestionJob] = useState<string | null>(null)
  const c = conversation.data
  const reply = text ?? c?.draft ?? ''

  const apply = (data: Conversation) => {
    queryClient.setQueryData(inboxKeys.detail(active.id, id), data)
    void queryClient.invalidateQueries({
      queryKey: inboxKeys.all(active.id),
      predicate: (q) => q.queryKey[3] === 'list',
    })
  }
  const act = useMutation({
    mutationFn: async (run: () => Promise<{ data: Conversation }>) => (await run()).data,
    onSuccess: apply,
  })
  const suggest = useMutation({
    mutationFn: async () => {
      const provider = providers.data?.find(
        (p) => p.managed.available || (p.byok.key && p.byok.key.status !== 'invalid'),
      )
      return unwrap(
        await api.POST('/workspaces/{workspaceId}/inbox/{conversationId}/suggest', {
          ...path,
          body: { provider: provider?.key ?? 'simulated', billing_mode: 'auto' },
        }),
      ).data
    },
    onSuccess: (d) => setSuggestionJob(d.generation_id),
  })
  const suggestion = useQuery({
    queryKey: ['workspaces', active.id, 'ai', 'generation', suggestionJob],
    enabled: suggestionJob !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/generations/{aiGenerationId}', {
          params: { path: { workspaceId: active.id, aiGenerationId: suggestionJob ?? '' } },
        }),
      ).data,
    refetchInterval: (q) =>
      q.state.data?.status === 'completed' || q.state.data?.status === 'failed' ? false : 1500,
  })
  useEffect(() => {
    if (suggestion.data?.status === 'completed')
      void queryClient.invalidateQueries({ queryKey: aiKeys.credits(active.id) })
  }, [suggestion.data?.status, queryClient, active.id])

  if (conversation.isPending) return <LoadingState />
  if (!c)
    return (
      <ErrorState
        requestId={
          conversation.error instanceof ApiError ? conversation.error.requestId : undefined
        }
        onRetry={() => void conversation.refetch()}
      />
    )
  const last = c.messages[c.messages.length - 1]
  const unconfirmed = last?.direction === 'out' && last.status === 'unknown'

  return (
    <section
      aria-labelledby="conversation-title"
      className="flex flex-col gap-4 rounded-card border border-border bg-surface p-4"
    >
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 id="conversation-title" className="text-lg font-semibold">
            {c.author_name}
            {c.author_handle && (
              <span className="ms-2 text-sm font-normal text-fg-muted">@{c.author_handle}</span>
            )}
          </h2>
          <p className="text-xs text-fg-muted">
            {t('inbox.onAccount', { account: c.account.name })}
            {c.is_simulated && (
              <span className="ms-2 rounded-full bg-warning/15 px-2 py-0.5 font-medium text-warning">
                {t('feed.simulated')}
              </span>
            )}
          </p>
        </div>
        <div className="flex flex-wrap items-end gap-2">
          <div className="w-48">
            <NativeSelect
              label={t('inbox.assign')}
              value={c.assigned_to?.id ?? ''}
              onChange={(e) =>
                act.mutate(async () =>
                  unwrap(
                    await api.PATCH('/workspaces/{workspaceId}/inbox/{conversationId}', {
                      ...path,
                      body: { assigned_to: e.target.value || null },
                    }),
                  ),
                )
              }
              options={[
                { value: '', label: t('inbox.nobody') },
                ...(people.data ?? [])
                  .filter((p) => p.can_handle_inbox)
                  .map((p) => ({ value: p.id, label: p.name })),
              ]}
            />
          </div>
          <Button
            onClick={() =>
              act.mutate(async () =>
                unwrap(
                  await api.PATCH('/workspaces/{workspaceId}/inbox/{conversationId}', {
                    ...path,
                    body: { status: c.status === 'open' ? 'done' : 'open' },
                  }),
                ),
              )
            }
          >
            {c.status === 'open' ? t('inbox.markDone') : t('inbox.reopen')}
          </Button>
        </div>
      </header>

      {(c.post.excerpt || c.post.url) && (
        <div className="rounded-control bg-surface-muted p-3 text-sm">
          <p className="mb-1 text-xs font-medium text-fg-muted">{t('inbox.onPost')}</p>
          <p>{c.post.excerpt}</p>
          {c.post.url && (
            <a
              href={c.post.url}
              target="_blank"
              rel="noopener noreferrer"
              className="mt-1 inline-flex items-center gap-1 text-xs font-medium text-accent hover:underline"
            >
              {t('feed.openOriginal')} <ExternalLink aria-hidden className="size-3" />
            </a>
          )}
        </div>
      )}

      <ol className="flex flex-col gap-3">
        {c.messages.map((m) => (
          <li
            key={m.id}
            className={cn(
              'max-w-[85%] rounded-card px-3 py-2 text-sm',
              m.direction === 'in' ? 'self-start bg-surface-muted' : 'self-end bg-accent/10',
            )}
          >
            <p className="mb-0.5 text-xs text-fg-muted">
              {m.author_name} ·{' '}
              {new Date(m.occurred_at).toLocaleString(i18n.language, {
                dateStyle: 'short',
                timeStyle: 'short',
              })}
            </p>
            <p className="whitespace-pre-wrap">{m.body}</p>
            {m.direction === 'out' && m.status !== 'sent' && (
              <p className="mt-1">
                <StatusBadge tone={m.status === 'failed' ? 'danger' : 'warning'}>
                  {t(`inbox.messageStatus.${m.status}`)}
                </StatusBadge>
                {m.error && <span className="block text-xs text-fg-muted">{m.error}</span>}
              </p>
            )}
          </li>
        ))}
      </ol>

      {unconfirmed && <Notice tone="warning">{t('inbox.unconfirmed')}</Notice>}
      <FormAlert error={act.error ?? suggest.error} />

      <div className="flex flex-col gap-2 border-t border-border pt-4">
        {c.pending_draft && (
          <Notice tone="info">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span>
                <strong>{t('inbox.pendingDraftTitle')}:</strong> {c.pending_draft.body} (
                {t('inbox.pendingDraftBy', { name: c.pending_draft.author_name })})
              </span>
              {canModerate && (
                <Button size="sm" variant="ghost" onClick={() => setText(c.pending_draft!.body)}>
                  {t('inbox.usePendingDraft')}
                </Button>
              )}
            </div>
          </Notice>
        )}
        {(savedReplies.data?.length ?? 0) > 0 && (
          <div className="max-w-xs">
            <NativeSelect
              label={t('inbox.savedReplies.label')}
              value=""
              onChange={(e) => {
                const chosen = savedReplies.data?.find((r) => r.id === e.target.value)
                if (chosen) setText(chosen.body)
              }}
              options={[
                { value: '', label: t('inbox.savedReplies.choose') },
                ...(savedReplies.data ?? []).map((r) => ({
                  value: r.id,
                  label: r.shortcut ? `${r.title} (/${r.shortcut})` : r.title,
                })),
              ]}
            />
          </div>
        )}
        <TextArea
          label={t('inbox.reply')}
          rows={3}
          maxLength={2000}
          value={reply}
          onChange={(e) => setText(e.target.value)}
          onBlur={() => {
            if (text !== null && text.trim() !== '' && text !== c.draft)
              act.mutate(async () =>
                unwrap(
                  await api.PUT('/workspaces/{workspaceId}/inbox/{conversationId}/draft', {
                    ...path,
                    body: { body: text },
                  }),
                ),
              )
          }}
        />
        {suggestion.data?.status === 'completed' && (
          <div className="flex flex-col gap-2 rounded-control border border-border p-3">
            <p className="text-xs font-medium text-fg-muted">
              {t('inbox.suggestions', { provider: suggestion.data.provider_name })}
            </p>
            {suggestion.data.outputs.map((o) => (
              <div key={o.id} className="flex items-start justify-between gap-3 text-sm">
                <p className="whitespace-pre-wrap">{o.text}</p>
                <Button size="sm" variant="ghost" onClick={() => setText(o.text)}>
                  {t('inbox.useSuggestion')}
                </Button>
              </div>
            ))}
            <p className="text-xs text-fg-muted">{t('inbox.suggestionNote')}</p>
          </div>
        )}
        {suggestion.data?.status === 'failed' && (
          <p className="text-sm text-danger">{suggestion.data.error?.message}</p>
        )}
        <div className="flex flex-wrap gap-2">
          {canModerate ? (
            <Button
              variant="primary"
              loading={act.isPending}
              unavailableReason={
                !c.can_reply
                  ? (c.reply_unavailable_reason ?? t('inbox.cantReply'))
                  : reply.trim() === ''
                    ? t('inbox.writeFirst')
                    : undefined
              }
              onClick={() =>
                act.mutate(
                  async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/inbox/{conversationId}/reply', {
                        ...path,
                        body: { body: reply.trim() },
                      }),
                    ),
                  {
                    onSuccess: (data) => {
                      setText(null)
                      // Keep it open even though it leaves the Open list, and confirm what happened.
                      onSent()
                      const out = data.messages[data.messages.length - 1]
                      notify(
                        out?.status === 'sent'
                          ? { title: t('inbox.sent'), tone: 'success' }
                          : { title: t('inbox.notSent'), tone: 'danger' },
                      )
                    },
                  },
                )
              }
            >
              {unconfirmed ? t('inbox.retrySame') : t('inbox.send')}
            </Button>
          ) : (
            <Button
              variant="primary"
              loading={act.isPending}
              unavailableReason={reply.trim() === '' ? t('inbox.writeFirst') : undefined}
              onClick={() =>
                act.mutate(
                  async () =>
                    unwrap(
                      await api.POST(
                        '/workspaces/{workspaceId}/inbox/{conversationId}/submit-draft',
                        {
                          ...path,
                          body: { body: reply.trim() },
                        },
                      ),
                    ),
                  {
                    onSuccess: () => {
                      setText(null)
                      notify({ title: t('inbox.draftSubmitted'), tone: 'success' })
                    },
                  },
                )
              }
            >
              {t('inbox.submitDraft')}
            </Button>
          )}
          {can('content.create') && (
            <Button
              icon={<Sparkles aria-hidden className="size-4" />}
              loading={
                suggest.isPending ||
                (suggestionJob !== null &&
                  suggestion.data?.status !== 'completed' &&
                  suggestion.data?.status !== 'failed')
              }
              unavailableReason={c.brand_id === null ? t('inbox.needBrand') : undefined}
              onClick={() => suggest.mutate()}
            >
              {t('inbox.suggest')}
            </Button>
          )}
        </div>
      </div>
    </section>
  )
}
