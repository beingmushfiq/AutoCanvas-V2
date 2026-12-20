import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Plus, Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { teamKeys, type Role } from './teamApi.ts'

const COMMON_PERMISSIONS = [
  'workspace.view',
  'brand.view',
  'brand.manage',
  'content.create',
  'content.edit',
  'content.approve',
  'content.publish',
  'inbox.draft_reply',
  'inbox.moderate',
  'analytics.view',
  'analytics.export',
  'automation.manage',
] as const

export function CustomRolesCard({ roles, canManage }: { roles: Role[]; canManage: boolean }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const [creating, setCreating] = useState(false)
  const [name, setName] = useState('')
  const [description, setDescription] = useState('')
  const [perms, setPerms] = useState<string[]>(['workspace.view', 'brand.view'])
  const isOwner = active.membership.role_keys.includes('owner')

  const grantable = COMMON_PERMISSIONS.filter((p) => isOwner || can(p))

  const create = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/roles', {
          params: { path: { workspaceId: active.id } },
          body: { name: name.trim(), description: description.trim() || null, permissions: perms },
        }),
      ).data,
    onSuccess: async () => {
      setName('')
      setDescription('')
      setPerms(['workspace.view', 'brand.view'])
      setCreating(false)
      await queryClient.invalidateQueries({ queryKey: teamKeys.roles(active.id) })
      notify({ title: t('team.roles.created'), tone: 'success' })
    },
  })

  const remove = useMutation({
    mutationFn: async (roleKey: string) =>
      unwrap(
        await api.DELETE('/workspaces/{workspaceId}/roles/{roleKey}', {
          params: { path: { workspaceId: active.id, roleKey } },
        }),
      ),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: teamKeys.roles(active.id) })
      notify({ title: t('team.roles.deleted'), tone: 'success' })
    },
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (name.trim().length >= 2 && perms.length > 0) create.mutate()
  }

  return (
    <Card
      title={t('team.roles.title')}
      actions={
        canManage && !creating ? (
          <Button
            size="sm"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => setCreating(true)}
          >
            {t('team.roles.create')}
          </Button>
        ) : undefined
      }
    >
      <p className="mb-3 text-sm text-fg-muted">{t('team.roles.description')}</p>
      <FormAlert error={create.error ?? remove.error} />
      {creating && (
        <form
          onSubmit={submit}
          className="mb-4 flex flex-col gap-3 rounded-control border border-border p-3"
        >
          <div className="grid gap-3 md:grid-cols-2">
            <TextField
              label={t('team.roles.name')}
              value={name}
              onChange={(e) => setName(e.target.value)}
              maxLength={60}
            />
            <TextField
              label={t('team.roles.descriptionLabel')}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              maxLength={200}
            />
          </div>
          <fieldset className="grid gap-1.5 sm:grid-cols-2 md:grid-cols-3">
            <legend className="mb-1 text-xs font-medium text-fg-muted">
              {t('team.roles.permissions')}
            </legend>
            {grantable.map((p) => (
              <label key={p} className="flex items-center gap-2 text-xs">
                <input
                  type="checkbox"
                  className="size-3.5 accent-(--accent)"
                  checked={perms.includes(p)}
                  onChange={() =>
                    setPerms((curr) =>
                      curr.includes(p) ? curr.filter((x) => x !== p) : [...curr, p],
                    )
                  }
                />
                <span>{p}</span>
              </label>
            ))}
          </fieldset>
          <div className="flex gap-2">
            <Button size="sm" type="submit" variant="primary" loading={create.isPending}>
              {t('team.roles.create')}
            </Button>
            <Button size="sm" variant="ghost" onClick={() => setCreating(false)}>
              {t('common.cancel')}
            </Button>
          </div>
        </form>
      )}
      <ul className="flex flex-col divide-y divide-border">
        {roles.map((role) => (
          <li key={role.key} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
            <div>
              <div className="flex items-center gap-2">
                <span className="font-medium text-fg">{role.name}</span>
                <StatusBadge tone={role.is_system ? 'info' : 'success'}>
                  {role.is_system ? t('team.roles.system') : t('team.roles.custom')}
                </StatusBadge>
              </div>
              <p className="text-xs text-fg-muted">
                {role.description ? `${role.description} · ` : ''}
                {t('team.roles.permissionsCount', { count: role.permissions.length })}
              </p>
            </div>
            {canManage && !role.is_system && (
              <Button
                size="sm"
                variant="ghost"
                icon={<Trash2 aria-hidden className="size-4" />}
                loading={remove.isPending && remove.variables === role.key}
                onClick={() => remove.mutate(role.key)}
              >
                {t('team.roles.delete')}
              </Button>
            )}
          </li>
        ))}
      </ul>
    </Card>
  )
}
