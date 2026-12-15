import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { usePeople } from '../inbox/inboxApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

/** Internal discussion on a post, with @mentions that notify people (E09-02). Never published. */
export function CommentsPanel({ contentId }: { contentId: string }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const people = usePeople(active.id)
  const key = ['workspaces', active.id, 'content', contentId, 'comments']
  const path = { params: { path: { workspaceId: active.id, contentId } } }
  const comments = useQuery({
    queryKey: key,
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/content/{contentId}/comments', path)).data,
  })
  const [body, setBody] = useState('')
  const [mentions, setMentions] = useState<string[]>([])
  const [mentionOpen, setMentionOpen] = useState(false)
  const act = useMutation({
    mutationFn: async (run: () => Promise<unknown>) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: key }),
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    act.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/content/{contentId}/comments', {
            ...path,
            body: { body, mention_ids: mentions },
          }),
        ),
      {
        onSuccess: () => {
          setBody('')
          setMentions([])
          setMentionOpen(false)
        },
      },
    )
  }

  return (
    <Card title={t('comments.title')}>
      <div className="flex flex-col gap-3">
        {comments.data?.length === 0 && (
          <p className="text-sm text-fg-muted">{t('comments.empty')}</p>
        )}
        <ol className="flex flex-col gap-3">
          {comments.data?.map((c) => (
            <li
              key={c.id}
              className={cn('flex flex-col gap-1 text-sm', c.resolved && 'opacity-60')}
            >
              <p className="text-xs text-fg-muted">
                <span className="font-medium text-fg">
                  {c.author?.name ?? t('comments.formerMember')}
                </span>
                {' · '}
                {t('comments.onVersion', { version: c.version_number })}
                {' · '}
                {new Date(c.created_at).toLocaleString(i18n.language, {
                  dateStyle: 'short',
                  timeStyle: 'short',
                })}
                {c.resolved && ` · ${t('comments.resolved')}`}
              </p>
              <p className="whitespace-pre-wrap">{c.body}</p>
              {c.mentions.length > 0 && (
                <p className="text-xs text-fg-muted">
                  {t('comments.mentioned', { names: c.mentions.map((m) => m.name).join(', ') })}
                </p>
              )}
              <div className="flex gap-2">
                {c.can_resolve && (
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                      act.mutate(async () =>
                        unwrap(
                          await api.PATCH(
                            '/workspaces/{workspaceId}/content/{contentId}/comments/{commentId}',
                            {
                              params: {
                                path: { workspaceId: active.id, contentId, commentId: c.id },
                              },
                              body: { resolved: !c.resolved },
                            },
                          ),
                        ),
                      )
                    }
                  >
                    {c.resolved ? t('comments.reopen') : t('comments.resolve')}
                  </Button>
                )}
                {c.can_delete && (
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                      act.mutate(async () =>
                        unwrap(
                          await api.DELETE(
                            '/workspaces/{workspaceId}/content/{contentId}/comments/{commentId}',
                            {
                              params: {
                                path: { workspaceId: active.id, contentId, commentId: c.id },
                              },
                            },
                          ),
                        ),
                      )
                    }
                  >
                    {t('comments.delete')}
                  </Button>
                )}
              </div>
            </li>
          ))}
        </ol>
        <FormAlert error={act.error} />
        <form onSubmit={submit} className="flex flex-col gap-2 border-t border-border pt-3">
          <TextArea
            label={t('comments.add')}
            rows={2}
            maxLength={5000}
            value={body}
            onChange={(e) => setBody(e.target.value)}
          />
          {mentionOpen ? (
            <fieldset className="flex flex-col gap-1">
              <legend className="mb-1 text-xs font-medium">{t('comments.mention')}</legend>
              {(people.data ?? []).map((p) => (
                <label key={p.id} className="flex items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    className="size-4 accent-(--accent)"
                    checked={mentions.includes(p.id)}
                    onChange={() =>
                      setMentions((m) =>
                        m.includes(p.id) ? m.filter((x) => x !== p.id) : [...m, p.id],
                      )
                    }
                  />
                  {p.name}
                </label>
              ))}
            </fieldset>
          ) : (
            <div>
              <Button size="sm" variant="ghost" onClick={() => setMentionOpen(true)}>
                {t('comments.mentionSomeone')}
              </Button>
            </div>
          )}
          <div>
            <Button
              type="submit"
              size="sm"
              loading={act.isPending}
              unavailableReason={body.trim() === '' ? t('comments.writeFirst') : undefined}
            >
              {mentions.length > 0
                ? t('comments.postAndNotify', { count: mentions.length })
                : t('comments.post')}
            </Button>
          </div>
        </form>
      </div>
    </Card>
  )
}
