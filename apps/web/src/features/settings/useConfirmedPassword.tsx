import { zodResolver } from '@hookform/resolvers/zod'
import { useCallback, useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'

const schema = z.object({ password: z.string().min(1) })

/**
 * Runs a sensitive action, first asking for the password when the server has no recent
 * confirmation (it answers 423 otherwise). Returns the runner and the dialog to render.
 */
export function useConfirmedPassword() {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const [failure, setFailure] = useState<unknown>(null)
  const [pending, setPending] = useState<(() => Promise<void>) | null>(null)
  const form = useForm({ resolver: zodResolver(schema), defaultValues: { password: '' } })

  const run = useCallback(async (action: () => Promise<void>) => {
    const status = unwrap(await api.GET('/auth/user/confirmed-password-status'))
    if (status.confirmed) {
      try {
        await action()
        return
      } catch (error) {
        if (!(error instanceof ApiError) || error.status !== 423) throw error
      }
    }
    setPending(() => action)
    setOpen(true)
  }, [])

  const submit = form.handleSubmit(async ({ password }) => {
    setFailure(null)
    try {
      unwrap(await api.POST('/auth/user/confirm-password', { body: { password } }))
    } catch (error) {
      setFailure(
        error instanceof ApiError && error.status === 422
          ? new Error(t('settings.security.wrongPassword'))
          : error,
      )
      return
    }
    setOpen(false)
    form.reset()
    const action = pending
    setPending(null)
    await action?.()
  })

  const dialog = (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next)
        if (!next) setPending(null)
      }}
      title={t('settings.security.confirmTitle')}
      description={t('settings.security.confirmBody')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-4">
        <FormAlert
          error={failure}
          message={
            failure instanceof Error && !(failure instanceof ApiError) ? failure.message : undefined
          }
        />
        <TextField
          label={t('auth.fields.password')}
          type="password"
          autoComplete="current-password"
          error={form.formState.errors.password && t('validation.required')}
          {...form.register('password')}
        />
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={() => setOpen(false)}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('settings.security.confirm')}
          </Button>
        </div>
      </form>
    </Dialog>
  )

  return { run, dialog }
}
