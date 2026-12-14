import { useQuery } from '@tanstack/react-query'
import { X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { feedKeys, useFeedAction } from './feedApi.ts'

/** Topics you follow, and resetting what the feed learned (E07-04). */
export function PreferencesDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const prefs = useQuery({
    queryKey: feedKeys.preferences(active.id),
    enabled: open,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/feed/preferences', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  const action = useFeedAction(active.id)
  const [topic, setTopic] = useState('')
  const [confirmReset, setConfirmReset] = useState(false)
  const topics = prefs.data?.topics ?? []
  const path = { params: { path: { workspaceId: active.id } } }

  const save = (next: string[]) =>
    action.mutate(
      async () =>
        unwrap(
          await api.PUT('/workspaces/{workspaceId}/feed/preferences', {
            ...path,
            body: { topics: next },
          }),
        ),
      {
        onSuccess: () => void prefs.refetch(),
      },
    )
  const addTopic = (event: FormEvent) => {
    event.preventDefault()
    const clean = topic.trim().replace(/^#/, '').toLowerCase()
    if (clean.length >= 2 && !topics.includes(clean)) save([...topics, clean])
    setTopic('')
  }

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('feed.prefs.title')}
      description={t('feed.prefs.description')}
    >
      <div className="flex flex-col gap-5">
        <FormAlert error={action.error} />
        <section className="flex flex-col gap-2">
          <h3 className="text-sm font-semibold">{t('feed.prefs.topics')}</h3>
          {topics.length === 0 && (
            <p className="text-sm text-fg-muted">{t('feed.prefs.noTopics')}</p>
          )}
          <ul className="flex flex-wrap gap-2">
            {topics.map((tp) => (
              <li
                key={tp}
                className="flex items-center gap-1 rounded-full border border-border ps-3 text-sm"
              >
                #{tp}
                <IconButton
                  size="sm"
                  label={t('feed.prefs.removeTopic', { topic: tp })}
                  icon={<X aria-hidden className="size-3" />}
                  onClick={() => save(topics.filter((x) => x !== tp))}
                />
              </li>
            ))}
          </ul>
          <form onSubmit={addTopic} className="flex items-end gap-2">
            <div className="flex-1">
              <TextField
                label={t('feed.prefs.addTopic')}
                value={topic}
                onChange={(e) => setTopic(e.target.value)}
                maxLength={40}
              />
            </div>
            <Button
              type="submit"
              unavailableReason={
                topics.length >= 8
                  ? t('feed.prefs.topicLimit')
                  : topic.trim().length < 2
                    ? t('feed.prefs.topicRequired')
                    : undefined
              }
              hintAlign="end"
            >
              {t('feed.prefs.add')}
            </Button>
          </form>
        </section>
        <section className="flex flex-col gap-2 border-t border-border pt-4">
          <h3 className="text-sm font-semibold">{t('feed.prefs.learned')}</h3>
          <p className="text-sm text-fg-muted">
            {t('feed.prefs.learnedBody', { count: prefs.data?.feedback_count ?? 0 })}
          </p>
          {confirmReset ? (
            <div className="flex flex-wrap items-center gap-2 text-sm">
              {t('feed.prefs.confirmReset')}
              <Button
                size="sm"
                variant="danger"
                loading={action.isPending}
                onClick={() =>
                  action.mutate(
                    async () =>
                      unwrap(
                        await api.POST('/workspaces/{workspaceId}/feed/preferences/reset', path),
                      ),
                    {
                      onSuccess: () => {
                        setConfirmReset(false)
                        void prefs.refetch()
                      },
                    },
                  )
                }
              >
                {t('feed.prefs.reset')}
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setConfirmReset(false)}>
                {t('common.cancel')}
              </Button>
            </div>
          ) : (
            <div>
              <Button size="sm" onClick={() => setConfirmReset(true)}>
                {t('feed.prefs.reset')}
              </Button>
            </div>
          )}
        </section>
      </div>
    </Dialog>
  )
}
