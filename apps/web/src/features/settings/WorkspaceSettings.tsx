import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { useSignedInUser } from '../auth/session.ts'
import { useWorkspace, workspacesQueryKey } from '../workspaces/workspaceStore.ts'
import { TimezoneField } from './TimezoneField.tsx'

const schema = z.object({
  name: z.string().trim().min(2).max(100),
  timezone: z.string().min(1),
  allow_self_approval: z.boolean(),
  currency: z
    .string()
    .trim()
    .regex(/^[A-Za-z]{3}$/),
  mfa_required: z.boolean(),
})

export function WorkspaceSettings() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const { active, can } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const [failure, setFailure] = useState<unknown>(null)
  const editable = can('workspace.manage')
  const form = useForm({
    resolver: zodResolver(schema),
    values: {
      name: active.name,
      timezone: active.timezone,
      allow_self_approval: active.allow_self_approval,
      currency: active.currency,
      mfa_required: active.mfa_required,
    },
  })
  const { errors } = form.formState

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}', {
          params: { path: { workspaceId: active.id } },
          body: { ...values, currency: values.currency.toUpperCase() },
        }),
      )
      await queryClient.invalidateQueries({ queryKey: workspacesQueryKey })
      notify({ title: t('settings.saved'), tone: 'success' })
    } catch (error) {
      if (
        !applyFieldErrors(error, form.setError, [
          'name',
          'timezone',
          'currency',
          'mfa_required',
          'allow_self_approval',
        ])
      )
        setFailure(error)
    }
  })

  return (
    <Card title={t('settings.workspace.title', { name: active.name })}>
      <form noValidate onSubmit={submit} className="flex max-w-lg flex-col gap-4">
        {!editable && <Notice>{t('settings.workspace.readOnly')}</Notice>}
        <FormAlert error={failure} />
        <fieldset disabled={!editable} className="flex flex-col gap-4">
          <TextField
            label={t('settings.workspace.name')}
            error={errors.name && t('validation.nameLength')}
            {...form.register('name')}
          />
          <TimezoneField error={errors.timezone?.message} {...form.register('timezone')} />
          <TextField
            label={t('settings.workspace.currency')}
            hint={t('settings.workspace.currencyHint')}
            maxLength={3}
            error={
              errors.currency &&
              (errors.currency.type === 'server'
                ? errors.currency.message
                : t('validation.currency'))
            }
            {...form.register('currency')}
          />
          {active.type === 'organization' && (
            <label className="flex items-start gap-2.5 text-sm text-fg">
              <input
                type="checkbox"
                className="mt-0.5 size-4 accent-(--accent)"
                disabled={!editable}
                {...form.register('allow_self_approval')}
              />
              <span>
                <span className="font-medium">{t('settings.workspace.selfApproval')}</span>
                <span className="block text-fg-muted">
                  {t('settings.workspace.selfApprovalHint')}
                </span>
              </span>
            </label>
          )}
          {active.type === 'organization' && (
            <div className="flex flex-col gap-1.5">
              <label className="flex items-start gap-2.5 text-sm text-fg">
                <input
                  type="checkbox"
                  className="mt-0.5 size-4 accent-(--accent)"
                  disabled={!editable || (!user.two_factor_enabled && !active.mfa_required)}
                  {...form.register('mfa_required')}
                />
                <span>
                  <span className="font-medium">{t('settings.workspace.requireMfa')}</span>
                  <span className="block text-fg-muted">
                    {t('settings.workspace.requireMfaHint')}
                  </span>
                </span>
              </label>
              {!user.two_factor_enabled && !active.mfa_required && (
                <p className="ms-6.5 text-xs text-fg-muted">
                  {t('settings.workspace.requireMfaSelfFirst')}
                </p>
              )}
            </div>
          )}
        </fieldset>
        {editable && (
          <div>
            <Button
              type="submit"
              variant="primary"
              loading={form.formState.isSubmitting}
              disabled={!form.formState.isDirty}
            >
              {t('common.save')}
            </Button>
          </div>
        )}
      </form>
    </Card>
  )
}
