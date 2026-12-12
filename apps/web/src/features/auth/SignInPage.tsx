import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { safeNextPath } from '../../lib/safeNextPath.ts'
import { pendingInvitation } from '../invitations/pendingInvitation.ts'
import { AuthLayout } from './AuthLayout.tsx'
import { meQueryKey, useCurrentUser } from './session.ts'

const credentialsSchema = z.object({
  email: z.email(),
  password: z.string().min(1),
  remember: z.boolean(),
})

const challengeSchema = z.object({ code: z.string().trim().min(1) })

export function SignInPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [params] = useSearchParams()
  const { data: user } = useCurrentUser()
  const [step, setStep] = useState<'credentials' | 'two-factor'>('credentials')
  const [useRecovery, setUseRecovery] = useState(false)
  const [failure, setFailure] = useState<unknown>(null)

  const destination = params.get('next')
    ? safeNextPath(params.get('next'))
    : pendingInvitation.get()
      ? '/invitations/accept'
      : '/'

  const credentials = useForm({
    resolver: zodResolver(credentialsSchema),
    defaultValues: { email: '', password: '', remember: false },
  })
  const challenge = useForm({ resolver: zodResolver(challengeSchema), defaultValues: { code: '' } })
  const codeInput = useRef<HTMLInputElement | null>(null)
  const codeField = challenge.register('code')

  // Move focus to the code field when the second step appears.
  useEffect(() => {
    if (step === 'two-factor') codeInput.current?.focus()
  }, [step])

  const finish = async () => {
    await queryClient.invalidateQueries({ queryKey: meQueryKey })
    await navigate(destination, { replace: true })
  }

  const submitCredentials = credentials.handleSubmit(async (values) => {
    setFailure(null)
    try {
      const result = unwrap(await api.POST('/auth/login', { body: values }))
      if (result.two_factor) {
        setStep('two-factor')
        return
      }
      await finish()
    } catch (error) {
      // Wrong email and wrong password share one message: no hint about which was wrong.
      setFailure(
        error instanceof ApiError && error.status === 422
          ? new Error(t('auth.signIn.invalid'))
          : error,
      )
    }
  })

  const submitChallenge = challenge.handleSubmit(async ({ code }) => {
    setFailure(null)
    try {
      unwrap(
        await api.POST('/auth/two-factor-challenge', {
          body: useRecovery ? { recovery_code: code } : { code },
        }),
      )
      await finish()
    } catch (error) {
      setFailure(
        error instanceof ApiError && error.status === 422
          ? new Error(t('auth.twoFactor.invalid'))
          : error,
      )
    }
  })

  if (user) return <Navigate to={destination} replace />

  if (step === 'two-factor') {
    return (
      <AuthLayout
        title={t('auth.twoFactor.title')}
        description={useRecovery ? t('auth.twoFactor.recoveryHint') : t('auth.twoFactor.hint')}
      >
        <form noValidate onSubmit={submitChallenge} className="flex flex-col gap-4">
          <FormAlert
            error={failure}
            message={
              failure instanceof Error && !(failure instanceof ApiError)
                ? failure.message
                : undefined
            }
          />
          <TextField
            key={useRecovery ? 'recovery' : 'code'}
            label={useRecovery ? t('auth.twoFactor.recoveryLabel') : t('auth.twoFactor.codeLabel')}
            autoComplete="one-time-code"
            inputMode={useRecovery ? 'text' : 'numeric'}

            error={challenge.formState.errors.code && t('validation.required')}
            {...codeField}
            ref={(el) => {
              codeField.ref(el)
              codeInput.current = el
            }}
          />
          <Button type="submit" variant="primary" loading={challenge.formState.isSubmitting}>
            {t('auth.twoFactor.submit')}
          </Button>
          <button
            type="button"
            className="text-sm font-medium text-accent hover:underline"
            onClick={() => {
              setUseRecovery((value) => !value)
              challenge.reset({ code: '' })
              setFailure(null)
              // The field remounts with a new label; put focus back on it.
              window.setTimeout(() => codeInput.current?.focus())
            }}
          >
            {useRecovery ? t('auth.twoFactor.useCode') : t('auth.twoFactor.useRecovery')}
          </button>
        </form>
      </AuthLayout>
    )
  }

  const { errors } = credentials.formState
  return (
    <AuthLayout
      title={t('auth.signIn.title')}
      description={t('auth.signIn.description')}
      footer={
        <>
          {t('auth.signIn.noAccount')}{' '}
          <Link
            to={`/sign-up${params.toString() ? `?${params}` : ''}`}
            className="font-medium text-accent hover:underline"
          >
            {t('auth.signUp.link')}
          </Link>
        </>
      }
    >
      <form noValidate onSubmit={submitCredentials} className="flex flex-col gap-4">
        <FormAlert
          error={failure}
          message={
            failure instanceof Error && !(failure instanceof ApiError) ? failure.message : undefined
          }
        />
        <TextField
          label={t('auth.fields.email')}
          type="email"
          autoComplete="email"

          error={errors.email && t('validation.email')}
          {...credentials.register('email')}
        />
        <TextField
          label={t('auth.fields.password')}
          type="password"
          autoComplete="current-password"
          error={errors.password && t('validation.required')}
          {...credentials.register('password')}
        />
        <div className="flex items-center justify-between gap-3">
          <label className="flex items-center gap-2 text-sm text-fg">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              {...credentials.register('remember')}
            />
            {t('auth.signIn.remember')}
          </label>
          <Link to="/forgot-password" className="text-sm font-medium text-accent hover:underline">
            {t('auth.signIn.forgot')}
          </Link>
        </div>
        <Button type="submit" variant="primary" loading={credentials.formState.isSubmitting}>
          {t('auth.signIn.submit')}
        </Button>
      </form>
    </AuthLayout>
  )
}
