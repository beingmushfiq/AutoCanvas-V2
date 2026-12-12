import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { clearHash, readHashParams } from '../../lib/hash.ts'
import { AuthLayout } from './AuthLayout.tsx'
import { confirmationIssue, newPasswordFields, passwordsMatch } from './passwordSchema.ts'

const schema = z.object(newPasswordFields).refine(passwordsMatch, confirmationIssue)

/** Reads token and email from the link's fragment once, then removes them from the address bar. */
function useResetLink() {
  const [link] = useState(() => {
    const p = readHashParams()
    const value = { token: p.get('token') ?? '', email: p.get('email') ?? '' }
    clearHash()
    return value
  })
  return link
}

export function ResetPasswordPage() {
  const { t } = useTranslation()
  const link = useResetLink()
  const [done, setDone] = useState(false)
  const [failure, setFailure] = useState<unknown>(null)
  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: { password: '', password_confirmation: '' },
  })
  const { errors } = form.formState

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      unwrap(
        await api.POST('/auth/reset-password', {
          body: { ...values, token: link.token, email: link.email },
        }),
      )
      setDone(true)
    } catch (error) {
      if (applyFieldErrors(error, form.setError, ['password'])) return
      // An invalid or expired token comes back as a validation error on "email".
      setFailure(
        error instanceof ApiError && error.status === 422
          ? new Error(t('auth.reset.invalidLink'))
          : error,
      )
    }
  })

  const invalid = !link.token || !link.email

  return (
    <AuthLayout
      title={t('auth.reset.title')}
      description={invalid ? undefined : t('auth.reset.description', { email: link.email })}
    >
      {done ? (
        <div className="flex flex-col gap-4">
          <Notice tone="success">{t('auth.reset.done')}</Notice>
          <Button asChild variant="primary">
            <Link to="/sign-in">{t('auth.signIn.link')}</Link>
          </Button>
        </div>
      ) : invalid ? (
        <div className="flex flex-col gap-4">
          <FormAlert message={t('auth.reset.invalidLink')} />
          <Button asChild variant="secondary">
            <Link to="/forgot-password">{t('auth.reset.requestNew')}</Link>
          </Button>
        </div>
      ) : (
        <form noValidate onSubmit={submit} className="flex flex-col gap-4">
          <FormAlert
            error={failure}
            message={
              failure instanceof Error && !(failure instanceof ApiError)
                ? failure.message
                : undefined
            }
          />
          <TextField
            label={t('auth.fields.newPassword')}
            type="password"
            autoComplete="new-password"

            hint={t('auth.passwordHint')}
            error={
              errors.password &&
              (errors.password.type === 'server'
                ? errors.password.message
                : t('validation.passwordLength'))
            }
            {...form.register('password')}
          />
          <TextField
            label={t('auth.fields.confirmPassword')}
            type="password"
            autoComplete="new-password"
            error={errors.password_confirmation && t('validation.passwordMismatch')}
            {...form.register('password_confirmation')}
          />
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('auth.reset.submit')}
          </Button>
        </form>
      )}
    </AuthLayout>
  )
}
