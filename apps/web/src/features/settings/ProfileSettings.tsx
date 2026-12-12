import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { meQueryKey, useSignedInUser } from '../auth/session.ts'
import { TimezoneField } from './TimezoneField.tsx'

const schema = z.object({ name: z.string().trim().min(1).max(100), timezone: z.string().min(1) })

export function ProfileSettings() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const [failure, setFailure] = useState<unknown>(null)
  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: { name: user.name, timezone: user.timezone },
  })

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      const updated = unwrap(await api.PATCH('/me', { body: values })).data
      queryClient.setQueryData(meQueryKey, updated)
      form.reset(values)
      notify({ title: t('settings.saved'), tone: 'success' })
    } catch (error) {
      if (!applyFieldErrors(error, form.setError, ['name', 'timezone'])) setFailure(error)
    }
  })

  return (
    <Card title={t('settings.profile.title')}>
      <form noValidate onSubmit={submit} className="flex max-w-lg flex-col gap-4">
        <FormAlert error={failure} />
        <TextField
          label={t('auth.fields.name')}
          autoComplete="name"
          error={form.formState.errors.name && t('validation.required')}
          {...form.register('name')}
        />
        <TextField
          label={t('auth.fields.email')}
          value={user.email}
          readOnly
          hint={t('settings.profile.emailHint')}
        />
        <TimezoneField
          error={form.formState.errors.timezone?.message}
          {...form.register('timezone')}
        />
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
      </form>
    </Card>
  )
}
