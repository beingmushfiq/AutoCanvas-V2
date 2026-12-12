import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { AuthLayout } from './AuthLayout.tsx'

const schema = z.object({ email: z.email() })

export function ForgotPasswordPage() {
  const { t } = useTranslation()
  const [sent, setSent] = useState(false)
  const [failure, setFailure] = useState<unknown>(null)
  const form = useForm({ resolver: zodResolver(schema), defaultValues: { email: '' } })

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      unwrap(await api.POST('/auth/forgot-password', { body: values }))
      setSent(true)
    } catch (error) {
      setFailure(error)
    }
  })

  return (
    <AuthLayout
      title={t('auth.forgot.title')}
      description={t('auth.forgot.description')}
      footer={
        <Link to="/sign-in" className="font-medium text-accent hover:underline">
          {t('auth.forgot.back')}
        </Link>
      }
    >
      {sent ? (
        <Notice tone="success">{t('auth.forgot.sent')}</Notice>
      ) : (
        <form noValidate onSubmit={submit} className="flex flex-col gap-4">
          <FormAlert error={failure} />
          <TextField
            label={t('auth.fields.email')}
            type="email"
            autoComplete="email"
            error={form.formState.errors.email && t('validation.email')}
            {...form.register('email')}
          />
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('auth.forgot.submit')}
          </Button>
        </form>
      )}
    </AuthLayout>
  )
}
