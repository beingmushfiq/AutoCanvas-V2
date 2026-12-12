import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { translateOr } from '../../i18n/dynamic.ts'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Select } from '../../components/ui/Select.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { teamKeys, type Role } from './teamApi.ts'

const schema = z.object({ email: z.email(), role_key: z.string().min(1) })

export function InviteMemberDialog({
  open,
  onOpenChange,
  roles,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  roles: Role[]
}) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const { active } = useWorkspace()
  const [failure, setFailure] = useState<unknown>(null)
  const isOwner = active.membership.role_keys.includes('owner')
  // Only owners may invite owners; the server enforces this too.
  const assignable = roles.filter((role) => role.key !== 'owner' || isOwner)
  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: { email: '', role_key: 'editor' },
  })

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/invitations', {
          params: { path: { workspaceId: active.id } },
          body: values,
        }),
      )
      await queryClient.invalidateQueries({ queryKey: teamKeys.invitations(active.id) })
      notify({ title: t('team.invite.sent', { email: values.email }), tone: 'success' })
      form.reset({ email: '', role_key: values.role_key })
      onOpenChange(false)
    } catch (error) {
      if (!applyFieldErrors(error, form.setError, ['email', 'role_key'])) setFailure(error)
    }
  })

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('team.invite.title')}
      description={t('team.invite.description', { workspace: active.name })}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-4">
        <FormAlert error={failure} />
        <TextField
          label={t('auth.fields.email')}
          type="email"
          error={
            form.formState.errors.email &&
            (form.formState.errors.email.message && form.formState.errors.email.type === 'server'
              ? form.formState.errors.email.message
              : t('validation.email'))
          }
          {...form.register('email')}
        />
        <Controller
          control={form.control}
          name="role_key"
          render={({ field }) => (
            <Select
              label={t('team.role')}
              value={field.value}
              onValueChange={field.onChange}
              options={assignable.map((role) => ({
                value: role.key,
                label: `${translateOr(`roles.${role.key}`, role.name)} — ${role.description}`,
              }))}
            />
          )}
        />
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={() => onOpenChange(false)}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('team.invite.submit')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}
