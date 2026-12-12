import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Monitor, ShieldOff } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { meQueryKey, useSignedInUser } from '../auth/session.ts'
import { confirmationIssue, newPasswordFields, passwordsMatch } from '../auth/passwordSchema.ts'
import { workspacesQueryKey } from '../workspaces/workspaceStore.ts'
import { useConfirmedPassword } from './useConfirmedPassword.tsx'

const passwordSchema = z
  .object({ current_password: z.string().min(1), ...newPasswordFields })
  .refine(passwordsMatch, confirmationIssue)

function ChangePasswordCard() {
  const { t } = useTranslation()
  const { notify } = useToast()
  const [failure, setFailure] = useState<unknown>(null)
  const form = useForm({
    resolver: zodResolver(passwordSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })
  const { errors } = form.formState

  const submit = form.handleSubmit(async (values) => {
    setFailure(null)
    try {
      unwrap(await api.PUT('/auth/user/password', { body: values }))
      form.reset()
      notify({ title: t('settings.security.passwordChanged'), tone: 'success' })
    } catch (error) {
      if (!applyFieldErrors(error, form.setError, ['current_password', 'password']))
        setFailure(error)
    }
  })

  return (
    <Card title={t('settings.security.passwordTitle')}>
      <form noValidate onSubmit={submit} className="flex max-w-lg flex-col gap-4">
        <p className="text-sm text-fg-muted">{t('settings.security.passwordBody')}</p>
        <FormAlert error={failure} />
        <TextField
          label={t('settings.security.currentPassword')}
          type="password"
          autoComplete="current-password"
          error={
            errors.current_password &&
            (errors.current_password.type === 'server'
              ? errors.current_password.message
              : t('validation.required'))
          }
          {...form.register('current_password')}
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
        <div>
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('settings.security.changePassword')}
          </Button>
        </div>
      </form>
    </Card>
  )
}

type Enrolment = { svg: string; secret: string }

function TwoFactorCard() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const queryClient = useQueryClient()
  const { run, dialog } = useConfirmedPassword()
  const [enrolment, setEnrolment] = useState<Enrolment | null>(null)
  const [codes, setCodes] = useState<string[] | null>(null)
  const [failure, setFailure] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)
  const codeForm = useForm({
    resolver: zodResolver(z.object({ code: z.string().trim().min(6) })),
    defaultValues: { code: '' },
  })

  const refresh = () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: meQueryKey }),
      queryClient.invalidateQueries({ queryKey: workspacesQueryKey }),
    ])

  const guarded = (action: () => Promise<void>) => async () => {
    setFailure(null)
    setBusy(true)
    try {
      await run(action)
    } catch (error) {
      setFailure(error)
    } finally {
      setBusy(false)
    }
  }

  const start = guarded(async () => {
    unwrap(await api.POST('/auth/user/two-factor-authentication'))
    const qr = unwrap(await api.GET('/auth/user/two-factor-qr-code'))
    const key = unwrap(await api.GET('/auth/user/two-factor-secret-key'))
    setEnrolment({ svg: qr.svg, secret: key.secretKey })
  })

  const showCodes = guarded(async () =>
    setCodes(unwrap(await api.GET('/auth/user/two-factor-recovery-codes'))),
  )
  const regenerate = guarded(async () => {
    unwrap(await api.POST('/auth/user/two-factor-recovery-codes'))
    setCodes(unwrap(await api.GET('/auth/user/two-factor-recovery-codes')))
  })
  const disable = guarded(async () => {
    unwrap(await api.DELETE('/auth/user/two-factor-authentication'))
    setCodes(null)
    await refresh()
  })

  const confirm = codeForm.handleSubmit(async ({ code }) => {
    setFailure(null)
    try {
      unwrap(await api.POST('/auth/user/confirmed-two-factor-authentication', { body: { code } }))
      setEnrolment(null)
      codeForm.reset()
      setCodes(unwrap(await api.GET('/auth/user/two-factor-recovery-codes')))
      await refresh()
    } catch (error) {
      if (error instanceof ApiError && error.status === 422)
        codeForm.setError('code', { type: 'server', message: t('auth.twoFactor.invalid') })
      else setFailure(error)
    }
  })

  return (
    <Card title={t('settings.security.twoFactorTitle')}>
      <div className="flex max-w-xl flex-col gap-4">
        <FormAlert error={failure} />
        {user.two_factor_enabled ? (
          <Notice tone="success">
            <span className="font-medium">{t('settings.security.twoFactorOn')}</span>
          </Notice>
        ) : (
          <p className="text-sm text-fg-muted">{t('settings.security.twoFactorBody')}</p>
        )}

        {enrolment && (
          <div className="flex flex-col gap-4 rounded-control border border-border p-4">
            <p className="text-sm">{t('settings.security.scan')}</p>
            {/* Rendered as an image so the server-generated SVG can never run script. */}
            <img
              src={`data:image/svg+xml;base64,${btoa(enrolment.svg)}`}
              alt={t('settings.security.qrAlt')}
              className="size-44 rounded-md bg-white p-2"
            />
            <p className="text-sm text-fg-muted">
              {t('settings.security.manualKey')}{' '}
              <code className="rounded bg-surface-muted px-1.5 py-0.5 font-mono text-fg select-all">
                {enrolment.secret}
              </code>
            </p>
            <form noValidate onSubmit={confirm} className="flex flex-wrap items-end gap-3">
              <TextField
                label={t('auth.twoFactor.codeLabel')}
                inputMode="numeric"
                autoComplete="one-time-code"
                error={
                  codeForm.formState.errors.code?.message ??
                  (codeForm.formState.errors.code && t('validation.required'))
                }
                {...codeForm.register('code')}
              />
              <Button type="submit" variant="primary" loading={codeForm.formState.isSubmitting}>
                {t('settings.security.activate')}
              </Button>
            </form>
          </div>
        )}

        {codes && (
          <div className="flex flex-col gap-2 rounded-control border border-border p-4">
            <p className="text-sm font-medium">{t('settings.security.recoveryTitle')}</p>
            <p className="text-sm text-fg-muted">{t('settings.security.recoveryBody')}</p>
            <ul className="grid grid-cols-2 gap-1 font-mono text-sm">
              {codes.map((code) => (
                <li key={code} className="select-all">
                  {code}
                </li>
              ))}
            </ul>
          </div>
        )}

        <div className="flex flex-wrap gap-2">
          {!user.two_factor_enabled && !enrolment && (
            <Button variant="primary" loading={busy} onClick={start}>
              {t('settings.security.turnOn')}
            </Button>
          )}
          {user.two_factor_enabled && (
            <>
              {!codes && (
                <Button loading={busy} onClick={showCodes}>
                  {t('settings.security.showCodes')}
                </Button>
              )}
              <Button loading={busy} onClick={regenerate}>
                {t('settings.security.regenerate')}
              </Button>
              <Button
                variant="danger"
                icon={<ShieldOff aria-hidden className="size-4" />}
                loading={busy}
                onClick={disable}
              >
                {t('settings.security.turnOff')}
              </Button>
            </>
          )}
        </div>
      </div>
      {dialog}
    </Card>
  )
}

function SessionsCard() {
  const { t, i18n } = useTranslation()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const key = ['me', 'sessions'] as const
  const sessions = useQuery({
    queryKey: key,
    queryFn: async () => unwrap(await api.GET('/me/sessions')).data,
  })
  const revoke = useMutation({
    mutationFn: async (id: string) =>
      unwrap(await api.DELETE('/me/sessions/{sessionId}', { params: { path: { sessionId: id } } })),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: key }),
  })
  const revokeOthers = useMutation({
    mutationFn: async () => unwrap(await api.DELETE('/me/sessions')),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: key })
      notify({ title: t('settings.security.othersSignedOut'), tone: 'success' })
    },
  })
  const others = sessions.data?.filter((s) => !s.is_current).length ?? 0

  return (
    <Card
      title={t('settings.security.sessionsTitle')}
      actions={
        others > 0 ? (
          <Button size="sm" loading={revokeOthers.isPending} onClick={() => revokeOthers.mutate()}>
            {t('settings.security.signOutOthers')}
          </Button>
        ) : undefined
      }
    >
      <FormAlert error={revoke.error ?? revokeOthers.error} />
      {sessions.isPending && <LoadingState rows={2} />}
      <ul className="flex flex-col divide-y divide-border">
        {sessions.data?.map((s) => (
          <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="flex items-start gap-3">
              <Monitor aria-hidden className="mt-0.5 size-4 text-fg-muted" />
              <div>
                <div className="text-sm text-fg">
                  {s.user_agent ?? t('settings.security.unknownDevice')}
                  {s.is_current && (
                    <span className="ms-2 rounded-full bg-success/12 px-2 py-0.5 text-xs font-medium text-success">
                      {t('settings.security.thisDevice')}
                    </span>
                  )}
                </div>
                <div className="text-xs text-fg-muted">
                  {s.ip_address ?? '—'} ·{' '}
                  {t('settings.security.lastActive', {
                    time: new Date(s.last_active_at).toLocaleString(i18n.language),
                  })}
                </div>
              </div>
            </div>
            {!s.is_current && (
              <Button
                size="sm"
                variant="ghost"
                loading={revoke.isPending && revoke.variables === s.id}
                onClick={() => revoke.mutate(s.id)}
              >
                {t('settings.security.signOut')}
              </Button>
            )}
          </li>
        ))}
      </ul>
    </Card>
  )
}

export function SecuritySettings() {
  return (
    <div className="flex flex-col gap-5">
      <TwoFactorCard />
      <ChangePasswordCard />
      <SessionsCard />
    </div>
  )
}
