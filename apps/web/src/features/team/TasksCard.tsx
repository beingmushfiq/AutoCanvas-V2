import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckSquare, Plus, Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import type { Member } from './teamApi.ts'

type Priority = 'low' | 'normal' | 'high'
type Status = 'open' | 'in_progress' | 'done'

export function TasksCard({ members }: { members: Member[] }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const key = ['workspaces', active.id, 'tasks'] as const
  const tasks = useQuery({
    queryKey: key,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/tasks', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  const [adding, setAdding] = useState(false)
  const [title, setTitle] = useState('')
  const [priority, setPriority] = useState<Priority>('normal')
  const [assignedTo, setAssignedTo] = useState('')

  const create = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/tasks', {
          params: { path: { workspaceId: active.id } },
          body: {
            title: title.trim(),
            priority,
            assigned_to: assignedTo || null,
          },
        }),
      ).data,
    onSuccess: async () => {
      setTitle('')
      setPriority('normal')
      setAssignedTo('')
      setAdding(false)
      await queryClient.invalidateQueries({ queryKey: key })
      notify({ title: t('team.tasks.created'), tone: 'success' })
    },
  })

  const update = useMutation({
    mutationFn: async ({ id, status }: { id: string; status: Status }) =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/tasks/{taskId}', {
          params: { path: { workspaceId: active.id, taskId: id } },
          body: { status },
        }),
      ).data,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: key }),
  })

  const remove = useMutation({
    mutationFn: async (id: string) =>
      unwrap(
        await api.DELETE('/workspaces/{workspaceId}/tasks/{taskId}', {
          params: { path: { workspaceId: active.id, taskId: id } },
        }),
      ),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: key }),
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (title.trim()) create.mutate()
  }

  return (
    <Card
      title={t('team.tasks.title')}
      actions={
        !adding ? (
          <Button
            size="sm"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => setAdding(true)}
          >
            {t('team.tasks.add')}
          </Button>
        ) : undefined
      }
    >
      <FormAlert error={create.error ?? update.error ?? remove.error} />
      {adding && (
        <form
          onSubmit={submit}
          className="mb-4 flex flex-col gap-3 rounded-control border border-border p-3"
        >
          <TextField
            label={t('team.tasks.titleLabel')}
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            maxLength={200}
          />
          <div className="grid gap-3 sm:grid-cols-2">
            <NativeSelect
              label={t('team.tasks.priority')}
              value={priority}
              onChange={(e) => setPriority(e.target.value as Priority)}
              options={(['low', 'normal', 'high'] as const).map((p) => ({
                value: p,
                label: t(`team.tasks.priorityLabel.${p}`),
              }))}
            />
            <NativeSelect
              label={t('team.tasks.assignee')}
              value={assignedTo}
              onChange={(e) => setAssignedTo(e.target.value)}
              options={[
                { value: '', label: t('team.tasks.unassigned') },
                ...members.map((m) => ({ value: m.user.id, label: m.user.name })),
              ]}
            />
          </div>
          <div className="flex gap-2">
            <Button size="sm" type="submit" variant="primary" loading={create.isPending}>
              {t('team.tasks.add')}
            </Button>
            <Button size="sm" variant="ghost" onClick={() => setAdding(false)}>
              {t('common.cancel')}
            </Button>
          </div>
        </form>
      )}
      {tasks.isSuccess && tasks.data.length === 0 ? (
        <EmptyState
          headingLevel={3}
          icon={CheckSquare}
          title={t('team.tasks.emptyTitle')}
          body={t('team.tasks.emptyBody')}
        />
      ) : (
        <ul className="flex flex-col divide-y divide-border">
          {(tasks.data ?? []).map((task) => (
            <li key={task.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
              <div className="min-w-0 flex-1">
                <p className="font-medium text-fg">{task.title}</p>
                <p className="text-xs text-fg-muted">
                  {t(`team.tasks.priorityLabel.${task.priority}`)}
                  {task.assigned_to ? ` · ${task.assigned_to.name}` : ''}
                </p>
              </div>
              <div className="flex items-center gap-2">
                <div className="w-36">
                  <NativeSelect
                    label={t('team.tasks.status')}
                    value={task.status}
                    onChange={(e) =>
                      update.mutate({ id: task.id, status: e.target.value as Status })
                    }
                    options={(['open', 'in_progress', 'done'] as const).map((s) => ({
                      value: s,
                      label: t(`team.tasks.statusLabel.${s}`),
                    }))}
                  />
                </div>
                <Button
                  size="sm"
                  variant="ghost"
                  icon={<Trash2 aria-hidden className="size-4" />}
                  aria-label={t('team.tasks.delete')}
                  onClick={() => remove.mutate(task.id)}
                />
              </div>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
