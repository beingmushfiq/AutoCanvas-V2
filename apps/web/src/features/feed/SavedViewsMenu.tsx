import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Bookmark, Check, ChevronDown, Plus, Trash2 } from 'lucide-react'
import { DropdownMenu } from 'radix-ui'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { cn } from '../../lib/cn.ts'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { feedKeys, useFeedViews, type FeedFilters } from './feedApi.ts'

const itemClass =
  'flex h-8 cursor-default items-center gap-2 rounded-md px-2.5 text-[13px] text-fg outline-none select-none data-highlighted:bg-surface-muted'

/**
 * Personal saved views for Social Hub (E07-03), as one toolbar menu: pick a view, save the current
 * filters under a name, or delete the view you're on.
 */
export function SavedViewsMenu({
  filters,
  onApply,
}: {
  filters: FeedFilters
  onApply: (filters: Record<string, unknown>) => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const views = useFeedViews(active.id)
  const [selectedId, setSelectedId] = useState('')
  const [naming, setNaming] = useState(false)
  const [name, setName] = useState('')
  const list = views.data ?? []
  const selected = list.find((view) => view.id === selectedId)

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
      setNaming(false)
      setSelectedId(view.id)
      await queryClient.invalidateQueries({ queryKey: feedKeys.views(active.id) })
      notify({ title: t('feed.views.saved'), tone: 'success' })
    },
    onError: () => notify({ title: t('feed.actionFailed'), tone: 'danger' }),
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
    onError: () => notify({ title: t('feed.actionFailed'), tone: 'danger' }),
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (name.trim()) createView.mutate()
  }

  return (
    <>
      <DropdownMenu.Root>
        <DropdownMenu.Trigger
          className={cn(
            'inline-flex h-8 items-center gap-1.5 rounded-control border px-2.5 text-[13px] whitespace-nowrap transition-colors data-[state=open]:bg-surface-muted',
            selected
              ? 'border-border-strong bg-surface-muted text-fg'
              : 'border-border bg-surface text-fg-muted hover:text-fg',
          )}
        >
          <Bookmark aria-hidden className="size-3.5 text-fg-subtle" />
          <span className="max-w-40 truncate font-medium">
            {selected?.name ?? t('feed.views.label')}
          </span>
          <ChevronDown aria-hidden className="size-3.5 text-fg-subtle" />
        </DropdownMenu.Trigger>
        <DropdownMenu.Portal>
          <DropdownMenu.Content
            align="end"
            sideOffset={4}
            className="z-50 w-60 rounded-control border border-border bg-surface-raised p-1 shadow-float"
          >
            <DropdownMenu.Item
              className={itemClass}
              onSelect={() => {
                setSelectedId('')
                onApply({})
              }}
            >
              <span className="w-3.5">
                {!selected && <Check aria-hidden className="size-3.5" />}
              </span>
              {t('feed.views.none')}
            </DropdownMenu.Item>
            {list.map((view) => (
              <DropdownMenu.Item
                key={view.id}
                className={itemClass}
                onSelect={() => {
                  setSelectedId(view.id)
                  onApply(view.filters as Record<string, unknown>)
                }}
              >
                <span className="w-3.5">
                  {view.id === selectedId && <Check aria-hidden className="size-3.5" />}
                </span>
                <span className="truncate">{view.name}</span>
              </DropdownMenu.Item>
            ))}
            <DropdownMenu.Separator className="my-1 h-px bg-border" />
            <DropdownMenu.Item className={itemClass} onSelect={() => setNaming(true)}>
              <Plus aria-hidden className="size-3.5 text-fg-muted" />
              {t('feed.views.saveCurrent')}
            </DropdownMenu.Item>
            {selected && (
              <DropdownMenu.Item
                className={cn(itemClass, 'text-danger')}
                onSelect={() => deleteView.mutate(selected.id)}
              >
                <Trash2 aria-hidden className="size-3.5" />
                {t('feed.views.deleteNamed', { name: selected.name })}
              </DropdownMenu.Item>
            )}
          </DropdownMenu.Content>
        </DropdownMenu.Portal>
      </DropdownMenu.Root>

      <Dialog
        open={naming}
        onOpenChange={setNaming}
        title={t('feed.views.saveCurrent')}
        description={t('feed.views.saveHint')}
      >
        <form onSubmit={submit} className="flex flex-col gap-4">
          <TextField
            label={t('feed.views.name')}
            placeholder={t('feed.views.namePlaceholder')}
            value={name}
            onChange={(event) => setName(event.target.value)}
            maxLength={100}
          />
          <div className="flex justify-end gap-2">
            <Button size="sm" variant="ghost" onClick={() => setNaming(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              size="sm"
              type="submit"
              variant="primary"
              loading={createView.isPending}
              disabled={!name.trim()}
            >
              {t('feed.views.save')}
            </Button>
          </div>
        </form>
      </Dialog>
    </>
  )
}
