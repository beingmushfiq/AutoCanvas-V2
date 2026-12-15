import { Bot, MessageCircle, User } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { usePeople } from '../inbox/inboxApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  messageTone,
  renderTemplate,
  useWaAction,
  useWaConversation,
  useWaConversations,
  useWaTemplates,
  type WaNumber,
} from './waApi.ts'

const FILTERS = ['open', 'mine', 'review', 'closed'] as const

/** Shared inbox (WHATSAPP_AUTOMATION.md §2): people take over from automation whenever they reply. */
export function WaInbox({ numbers }: { numbers: WaNumber[] }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const [filter, setFilter] = useState<(typeof FILTERS)[number]>('open')
  const list = useWaConversations(active.id, filter)
  const selected = params.get('conversation') ?? list.data?.[0]?.id ?? null
  const select = (id: string) =>
    setParams((p) => ({ ...Object.fromEntries(p), conversation: id }), { replace: true })
  if (numbers.length === 0) return null

  return (
    <div className="grid min-h-[32rem] gap-4 lg:grid-cols-[20rem_minmax(0,1fr)]">
      <div className="flex flex-col gap-2">
        <div role="group" aria-label={t('wa.inbox.filter')} className="flex flex-wrap gap-1">
          {FILTERS.map((f) => (
            <button
              key={f}
              type="button"
              aria-pressed={filter === f}
              onClick={() => setFilter(f)}
              className={cn(
                'rounded-full px-3 py-1 text-sm',
                filter === f
                  ? 'bg-accent text-accent-contrast'
                  : 'bg-surface-muted text-fg-muted hover:text-fg',
              )}
            >
              {t(`wa.inbox.filters.${f}`)}
            </button>
          ))}
        </div>
        {list.isPending ? (
          <LoadingState />
        ) : (list.data ?? []).length === 0 ? (
          <p className="p-4 text-sm text-fg-muted">{t('wa.inbox.empty')}</p>
        ) : (
          <ul className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
            {list.data?.map((c) => (
              <li key={c.id}>
                <button
                  type="button"
                  onClick={() => select(c.id)}
                  aria-current={c.id === selected ? 'true' : undefined}
                  className="flex w-full flex-col gap-0.5 px-3 py-2.5 text-start hover:bg-surface-muted aria-[current=true]:bg-accent/10"
                >
                  <span className="flex items-center justify-between gap-2">
                    <span className="truncate font-medium">
                      {c.contact.name ?? `+${c.contact.wa_id}`}
                    </span>
                    {c.unread > 0 && (
                      <span className="rounded-full bg-accent px-1.5 text-xs text-accent-contrast">
                        {c.unread}
                      </span>
                    )}
                  </span>
                  <span className="truncate text-xs text-fg-muted">
                    {c.last_message?.body ?? t('wa.inbox.noMessages')}
                  </span>
                  <span className="flex items-center gap-2 text-xs text-fg-muted">
                    {c.control === 'automation' ? (
                      <Bot aria-hidden className="size-3.5" />
                    ) : (
                      <User aria-hidden className="size-3.5" />
                    )}
                    {t(`wa.control.${c.control}`)}
                    {c.review_reason && (
                      <span className="text-warning">· {t('wa.inbox.toReview')}</span>
                    )}
                    {c.last_message_at &&
                      ` · ${new Date(c.last_message_at).toLocaleString(i18n.language, { dateStyle: 'short', timeStyle: 'short' })}`}
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
      {selected ? (
        <Conversation id={selected} />
      ) : (
        <EmptyState
          icon={MessageCircle}
          title={t('wa.inbox.pickTitle')}
          body={t('wa.inbox.pickBody')}
        />
      )}
    </div>
  )
}

function Conversation({ id }: { id: string }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const conversation = useWaConversation(active.id, id)
  const templates = useWaTemplates(active.id)
  const people = usePeople(active.id)
  const action = useWaAction(active.id)
  const [mode, setMode] = useState<'text' | 'template'>('text')
  const [body, setBody] = useState('')
  const [templateId, setTemplateId] = useState('')
  const [vars, setVars] = useState<string[]>([])
  if (conversation.isPending) return <LoadingState />
  if (!conversation.data) return <FormAlert error={conversation.error} />
  const c = conversation.data
  const path = { params: { path: { workspaceId: active.id, conversationId: c.id } } }
  const approved = (templates.data ?? []).filter((x) => x.status === 'approved')
  const template = approved.find((x) => x.id === templateId)
  const windowOpen = c.window_open_until !== null
  const update = (change: {
    status?: 'open' | 'pending' | 'closed'
    control?: 'human' | 'automation'
    assigned_to?: string | null
    review_done?: boolean
  }) =>
    action.mutate(async () =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/whatsapp/conversations/{conversationId}', {
          ...path,
          body: change,
        }),
      ),
    )
  const send = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST(
            '/workspaces/{workspaceId}/whatsapp/conversations/{conversationId}/messages',
            {
              ...path,
              body:
                mode === 'text'
                  ? { kind: 'text', body }
                  : { kind: 'template', template_id: templateId, variables: vars },
            },
          ),
        ),
      {
        onSuccess: () => {
          setBody('')
          setVars([])
        },
      },
    )
  }

  return (
    <section
      aria-labelledby="wa-conversation"
      className="flex min-w-0 flex-col gap-3 rounded-card border border-border bg-surface p-4"
    >
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 id="wa-conversation" className="font-semibold">
            {c.contact.name ?? `+${c.contact.wa_id}`}
          </h2>
          <p className="text-xs text-fg-muted">
            +{c.contact.wa_id} · {c.number.display_number}
            {c.contact.suppressed && <span className="text-danger"> · {t('wa.suppressed')}</span>}
          </p>
        </div>
        <div className="flex flex-wrap items-end gap-2">
          <div className="w-40">
            <NativeSelect
              label={t('wa.inbox.assignee')}
              value={c.assigned_to?.id ?? ''}
              onChange={(e) => update({ assigned_to: e.target.value || null })}
              options={[
                { value: '', label: t('wa.inbox.unassigned') },
                ...(people.data ?? [])
                  .filter((p) => p.can_handle_inbox)
                  .map((p) => ({ value: p.id, label: p.name })),
              ]}
            />
          </div>
          {c.control === 'automation' ? (
            <Button size="sm" onClick={() => update({ control: 'human' })}>
              {t('wa.inbox.takeOver')}
            </Button>
          ) : (
            <Button
              size="sm"
              variant="ghost"
              unavailableReason={c.review_reason ? t('wa.inbox.reviewFirst') : undefined}
              onClick={() => update({ control: 'automation' })}
            >
              {t('wa.inbox.handBack')}
            </Button>
          )}
          {c.status !== 'closed' ? (
            <Button size="sm" variant="ghost" onClick={() => update({ status: 'closed' })}>
              {t('wa.inbox.close')}
            </Button>
          ) : (
            <Button size="sm" variant="ghost" onClick={() => update({ status: 'open' })}>
              {t('wa.inbox.reopen')}
            </Button>
          )}
        </div>
      </div>
      {c.review_reason && (
        <Notice
          tone="warning"
          action={
            <Button size="sm" onClick={() => update({ review_done: true })}>
              {t('wa.inbox.reviewed')}
            </Button>
          }
        >
          {c.review_reason}
        </Notice>
      )}
      {c.control === 'automation' && <Notice>{t('wa.inbox.automationNote')}</Notice>}
      {c.flow && Object.keys(c.flow.answers).length > 0 && (
        <p className="text-xs text-fg-muted">
          {t('wa.inbox.flowAnswers', { flow: c.flow.name ?? '' })}:{' '}
          {Object.entries(c.flow.answers)
            .map(([k, v]) => `${k.replace(/_/g, ' ')}: ${v}`)
            .join(' · ')}
        </p>
      )}

      <ol
        aria-label={t('wa.inbox.messages')}
        className="flex max-h-[28rem] flex-col gap-2 overflow-y-auto rounded-control bg-surface-muted p-3"
      >
        {(c.messages ?? []).length === 0 && (
          <li className="text-sm text-fg-muted">{t('wa.inbox.noMessages')}</li>
        )}
        {c.messages?.map((m) => (
          <li
            key={m.id}
            className={cn(
              'flex max-w-[85%] flex-col gap-0.5 rounded-card px-3 py-2 text-sm',
              m.direction === 'in' ? 'self-start bg-surface' : 'self-end bg-accent/12',
            )}
          >
            <span className="whitespace-pre-wrap">{m.body}</span>
            <span className="flex flex-wrap items-center gap-2 text-xs text-fg-muted">
              {new Date(m.at).toLocaleTimeString(i18n.language, { timeStyle: 'short' })}
              {m.direction === 'out' && (
                <>
                  <span>
                    · {t(`wa.origin.${m.origin}`)}
                    {m.sent_by ? ` (${m.sent_by})` : ''}
                  </span>
                  <StatusBadge tone={messageTone[m.status]}>
                    {t(`wa.status.${m.status}`)}
                  </StatusBadge>
                </>
              )}
            </span>
            {m.error && <span className="text-xs text-danger">{m.error}</span>}
          </li>
        ))}
      </ol>

      <form noValidate onSubmit={send} className="flex flex-col gap-2">
        <div role="group" aria-label={t('wa.inbox.messageType')} className="flex gap-1">
          {(['text', 'template'] as const).map((k) => (
            <button
              key={k}
              type="button"
              aria-pressed={mode === k}
              onClick={() => setMode(k)}
              className={cn(
                'rounded-full px-3 py-1 text-sm',
                mode === k ? 'bg-accent text-accent-contrast' : 'bg-surface-muted text-fg-muted',
              )}
            >
              {t(`wa.inbox.mode.${k}`)}
            </button>
          ))}
        </div>
        <p className="text-xs text-fg-muted">
          {windowOpen && c.window_open_until
            ? t('wa.inbox.windowOpen', {
                time: new Date(c.window_open_until).toLocaleString(i18n.language, {
                  dateStyle: 'short',
                  timeStyle: 'short',
                }),
              })
            : t('wa.inbox.windowClosed')}
        </p>
        {mode === 'text' ? (
          <TextArea
            label={t('wa.inbox.reply')}
            rows={3}
            maxLength={4096}
            value={body}
            onChange={(e) => setBody(e.target.value)}
          />
        ) : (
          <div className="flex flex-col gap-2">
            <NativeSelect
              label={t('wa.inbox.template')}
              value={templateId}
              onChange={(e) => {
                setTemplateId(e.target.value)
                setVars([])
              }}
              options={[
                {
                  value: '',
                  label: approved.length ? t('wa.inbox.chooseTemplate') : t('wa.inbox.noApproved'),
                },
                ...approved.map((x) => ({
                  value: x.id,
                  label: `${x.name} (${t(`wa.categories.${x.category}`)})`,
                })),
              ]}
            />
            {template &&
              Array.from({ length: template.variable_count }, (_, i) => (
                <TextField
                  key={i}
                  label={t('wa.inbox.variable', { number: i + 1 })}
                  value={vars[i] ?? ''}
                  onChange={(e) => setVars((v) => Object.assign([...v], { [i]: e.target.value }))}
                />
              ))}
            {template && (
              <p className="rounded-control bg-surface-muted p-2 text-sm whitespace-pre-wrap">
                {renderTemplate(template.body, vars)}
              </p>
            )}
          </div>
        )}
        <FormAlert error={action.error} />
        <div>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={
              mode === 'text'
                ? !windowOpen
                  ? t('wa.inbox.useTemplate')
                  : body.trim() === ''
                    ? t('wa.inbox.writeFirst')
                    : undefined
                : !template
                  ? t('wa.inbox.chooseTemplate')
                  : undefined
            }
          >
            {t('wa.inbox.send')}
          </Button>
        </div>
      </form>
    </section>
  )
}
