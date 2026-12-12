import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors, browserTimezone } from '../../lib/forms.ts'
import { meQueryKey } from '../auth/session.ts'
import { useWorkspace, workspacesQueryKey } from './workspaceStore.ts'

const schema = z.object({
  name: z.string().trim().min(2).max(100),
  organization_name: z.string().trim().max(100),
})

export function CreateWorkspaceDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { setActive } = useWorkspace()
  const [failure, setFailure] = useState<unknown>(null)
  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: { name: '', organization_name: '' },
  })

  const submit = form.handleSubmit(async ({ name, organization_name }) => {
    setFailure(null)
    try {
      const workspace = unwrap(
        await api.POST('/workspaces', {
          body: {
            name,
            organization_name: organization_name || undefined,
            timezone: browserTimezone(),
          },
        }),
      ).data
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: workspacesQueryKey }),
        queryClient.invalidateQueries({ queryKey: meQueryKey }),
      ])
      setActive(workspace.id)
      form.reset()
      onOpenChange(false)
    } catch (error) {
      if (!applyFieldErrors(error, form.setError, ['name', 'organization_name'])) setFailure(error)
    }
  })

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('workspaces.create.title')}
      description={t('workspaces.create.description')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-4">
        <FormAlert error={failure} />
        <TextField
          label={t('workspaces.create.name')}
          error={form.formState.errors.name && t('validation.nameLength')}
          {...form.register('name')}
        />
        <TextField
          label={t('workspaces.create.organization')}
          hint={t('workspaces.create.organizationHint')}
          {...form.register('organization_name')}
        />
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={() => onOpenChange(false)}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('workspaces.create.submit')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}
