import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { translateOr } from '../../i18n/dynamic.ts'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Select } from '../../components/ui/Select.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { teamKeys, type Member, type Role } from './teamApi.ts'

interface Props {
  member: Member | null
  roles: Role[]
  onOpenChange: (open: boolean) => void
}

export function ChangeRoleDialog({ member, roles, onOpenChange }: Props) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { active } = useWorkspace()
  const isOwner = active.membership.role_keys.includes('owner')
  const [roleKey, setRoleKey] = useState<string | undefined>(undefined)
  const current = member?.role_keys[0]

  const save = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/members/{memberId}', {
          params: { path: { workspaceId: active.id, memberId: member?.id ?? '' } },
          body: { role_keys: [roleKey ?? current ?? 'viewer'] },
        }),
      ),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: teamKeys.members(active.id) })
      onOpenChange(false)
    },
  })

  return (
    <Dialog
      open={member !== null}
      onOpenChange={(open) => {
        if (!open) {
          setRoleKey(undefined)
          save.reset()
        }
        onOpenChange(open)
      }}
      title={t('team.changeRole.title', { name: member?.user.name ?? '' })}
    >
      <div className="flex flex-col gap-4">
        <FormAlert error={save.error} />
        <Select
          label={t('team.role')}
          value={roleKey ?? current}
          onValueChange={setRoleKey}
          options={roles
            .filter((role) => role.key !== 'owner' || isOwner)
            .map((role) => ({
              value: role.key,
              label: `${translateOr(`roles.${role.key}`, role.name)} — ${role.description}`,
            }))}
        />
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={() => onOpenChange(false)}>
            {t('common.cancel')}
          </Button>
          <Button variant="primary" loading={save.isPending} onClick={() => save.mutate()}>
            {t('common.save')}
          </Button>
        </div>
      </div>
    </Dialog>
  )
}
