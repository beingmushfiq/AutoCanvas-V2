import { useMutation, useQueryClient } from '@tanstack/react-query'
import { BookmarkPlus, Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { feedKeys, useFeedViews, type FeedFilters } from './feedApi.ts'

interface SavedViewsBarProps {
  filters: FeedFilters
  onApply: (filters: Record<string, unknown>) => void
}

/** Personal saved-view picker for Social Hub (E07-03). */
export function SavedViewsBar({ filters, onApply }: SavedViewsBarProps) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const views = useFeedViews(active.id)
  const [selectedId, setSelectedId] = useState('')
  const [saving, setSaving] = useState(false)
  const [name, setName] = useState('')

  const createView = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/feed/views', {
          params: { path: { workspaceId: active.id } },
          body: {
            name: name.trim(),
            filters: {
              ...(filters.mode ? { mode: filters.mode } : {}),
              ...(filters.q ? { q: filters.q } : {}),
              ...(filters.format ? { format: filters.format } : {}),
              ...(filters.since_days ? { since_days: filters.since_days } : {}),
              ...(filters.brand_id ? { brand_id: filters.brand_id } : {}),
            },
          },
        }),
      ).data,
    onSuccess: async (view) => {
      setName('')
      setSaving(false)
      setSelectedId(view.id)
      await queryClient.invalidateQueries({ queryKey: feedKeys.views(active.id) })
      notify({ title: t('feed.views.saved'), tone: 'success' })
    },
  })

  const deleteView = useMutation({
    mutationFn: async (id: string) =>
      unwrap(
        await api.DELETE('/workspaces/{workspaceId}/feed/views/{feedViewId}', {
          params: { path: { workspaceId: active.id, feedViewId: id } },
        }),
      ),
    onSuccess: async () => {
      setSelectedId('')
      await queryClient.invalidateQueries({ queryKey: feedKeys.views(active.id) })
      notify({ title: t('feed.views.deleted'), tone: 'success' })
    },
  })

  const list = views.data ?? []
  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (name.trim()) createView.mutate()
  }

  return (
    <div className="mb-4 flex flex-wrap items-end gap-2">
      <div className="min-w-48">
        <NativeSelect
          label={t('feed.views.label')}
          value={selectedId}
          onChange={(e) => {
            const id = e.target.value
            setSelectedId(id)
            const chosen = list.find((v) => v.id === id)
            onApply(chosen ? (chosen.filters as Record<string, unknown>) : {})
          }}
          options={[
            { value: '', label: t('feed.views.none') },
            ...list.map((v) => ({ value: v.id, label: v.name })),
          ]}
        />
      </div>
      {selectedId && (
        <Button
          size="sm"
          variant="ghost"
          icon={<Trash2 aria-hidden className="size-4" />}
          loading={deleteView.isPending}
          onClick={() => deleteView.mutate(selectedId)}
        >
          {t('feed.views.delete')}
        </Button>
      )}
      {saving ? (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
          <div className="min-w-48">
            <TextField
              label={t('feed.views.name')}
              placeholder={t('feed.views.namePlaceholder')}
              value={name}
              onChange={(e) => setName(e.target.value)}
              maxLength={100}
            />
          </div>
          <Button size="sm" type="submit" variant="primary" loading={createView.isPending}>
            {t('feed.views.save')}
          </Button>
          <Button size="sm" variant="ghost" onClick={() => setSaving(false)}>
            {t('common.cancel')}
          </Button>
        </form>
      ) : (
        <Button
          size="sm"
          icon={<BookmarkPlus aria-hidden className="size-4" />}
          onClick={() => setSaving(true)}
        >
          {t('feed.views.save')}
        </Button>
      )}
    </div>
  )
}
