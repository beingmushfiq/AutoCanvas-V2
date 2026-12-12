import { zodResolver } from '@hookform/resolvers/zod'
import { MailCheck } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { z } from 'zod'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors, browserTimezone } from '../../lib/forms.ts'
import { AuthLayout } from './AuthLayout.tsx'
import { confirmationIssue, newPasswordFields, passwordsMatch } from './passwordSchema.ts'

const schema = z
  .object({
    name: z.string().trim().min(1).max(100),
    email: z.email().max(254),
    ...newPasswordFields,
  })
  .refine(passwordsMatch, confirmationIssue)

export function SignUpPage() {
  const { t, i18n } = useTranslation()
  const [params] = useSearchParams()
  const [sentTo, setSentTo] = useState<string | null>(null)
  const [failure, setFailure] = useState<unknown>(null)

  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: {
      name: '',
      email: params.get('email') ?? '',
      password: '',
      password_confirmation: '',
    },
  })
  const { errors } = form.formState

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      unwrap(
        await api.POST('/auth/register', {
          body: { ...values, timezone: browserTimezone(), locale: i18n.language },
        }),
      )
      setSentTo(values.email)
    } catch (error) {
      if (
        !applyFieldErrors(error, form.setError, [
          'name',
          'email',
          'password',
          'password_confirmation',
        ])
      )
        setFailure(error)
    }
  })

  if (sentTo) {
    return (
      <AuthLayout title={t('auth.signUp.checkEmailTitle')}>
        <EmptyState
          icon={MailCheck}
          title={t('auth.signUp.checkEmailHeading', { email: sentTo })}
          body={t('auth.signUp.checkEmailBody')}
          action={
            <Button asChild variant="secondary">
              <Link to={`/sign-in${params.toString() ? `?${params}` : ''}`}>
                {t('auth.signIn.link')}
              </Link>
            </Button>
          }
        />
      </AuthLayout>
    )
  }

  return (
    <AuthLayout
      title={t('auth.signUp.title')}
      description={t('auth.signUp.description')}
      footer={
        <>
          {t('auth.signUp.haveAccount')}{' '}
          <Link
            to={`/sign-in${params.toString() ? `?${params}` : ''}`}
            className="font-medium text-accent hover:underline"
          >
            {t('auth.signIn.link')}
          </Link>
        </>
      }
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-4">
        <FormAlert error={failure} />
        <TextField
          label={t('auth.fields.name')}
          autoComplete="name"
          error={errors.name?.message && t('validation.required')}
          {...form.register('name')}
        />
        <TextField
          label={t('auth.fields.email')}
          type="email"
          autoComplete="email"
          error={
            errors.email &&
            (errors.email.type === 'server' ? errors.email.message : t('validation.email'))
          }
          {...form.register('email')}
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
          {t('auth.signUp.submit')}
        </Button>
      </form>
    </AuthLayout>
  )
}
