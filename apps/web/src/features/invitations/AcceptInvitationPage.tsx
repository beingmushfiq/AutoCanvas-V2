import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { MailX, Users } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { translateOr } from '../../i18n/dynamic.ts'
import { Link, useNavigate } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { clearHash, readHashParams } from '../../lib/hash.ts'
import { writeStored } from '../../lib/storage.ts'
import { AuthLayout } from '../auth/AuthLayout.tsx'
import { meQueryKey, useCurrentUser } from '../auth/session.ts'
import { ACTIVE_WORKSPACE_KEY, workspacesQueryKey } from '../workspaces/workspaceStore.ts'
import { pendingInvitation } from './pendingInvitation.ts'

/** Takes the token from the link fragment (or a pending one saved before sign-in). */
function useInvitationToken(): string | null {
  const [token] = useState(() => {
    const fromLink = readHashParams().get('token')
    clearHash()
    if (fromLink) pendingInvitation.set(fromLink)
    return fromLink ?? pendingInvitation.get()
  })
  return token
}

export function AcceptInvitationPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const token = useInvitationToken()
  const { data: user, isPending: userPending } = useCurrentUser()

  const lookup = useQuery({
    queryKey: ['invitation', token],
    enabled: Boolean(token),
    retry: false,
    queryFn: async () =>
      unwrap(await api.POST('/invitations/lookup', { body: { token: token ?? '' } })).data,
  })

  const accept = useMutation({
    mutationFn: async () =>
      unwrap(await api.POST('/invitations/accept', { body: { token: token ?? '' } })).data,
    onSuccess: async (workspace) => {
      pendingInvitation.clear()
      writeStored(ACTIVE_WORKSPACE_KEY, workspace.id)
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: workspacesQueryKey }),
        queryClient.invalidateQueries({ queryKey: meQueryKey }),
      ])
      await navigate('/home', { replace: true })
    },
  })

  // A dead link should not keep redirecting the user here after sign-in.
  useEffect(() => {
    if (lookup.isError) pendingInvitation.clear()
  }, [lookup.isError])

  if (!token || lookup.isError) {
    return (
      <AuthLayout title={t('invitations.title')}>
        <EmptyState
          icon={MailX}
          title={t('invitations.invalidTitle')}
          body={t('invitations.invalidBody')}
          action={
            <Button asChild variant="secondary">
              <Link to="/">{t('placeholder.goHome')}</Link>
            </Button>
          }
        />
      </AuthLayout>
    )
  }

  if (lookup.isPending || userPending) {
    return (
      <AuthLayout title={t('invitations.title')}>
        <LoadingState />
      </AuthLayout>
    )
  }

  const invite = lookup.data
  const next = encodeURIComponent('/invitations/accept')
  const role = translateOr(`roles.${invite.role_key}`, invite.role_key)
  const mismatch = user && user.email.toLowerCase() !== invite.email.toLowerCase()

  return (
    <AuthLayout title={t('invitations.title')}>
      <div className="flex flex-col gap-5">
        <EmptyState
          className="py-4"
          icon={Users}
          title={t('invitations.heading', { workspace: invite.workspace_name })}
          body={t('invitations.body', {
            inviter: invite.inviter_name ?? t('invitations.someone'),
            role,
            email: invite.email,
          })}
        />
        {!user && (
          <div className="flex flex-col gap-2">
            <Button asChild variant="primary">
              <Link to={`/sign-in?next=${next}`}>{t('invitations.signInToAccept')}</Link>
            </Button>
            <Button asChild variant="secondary">
              <Link to={`/sign-up?email=${encodeURIComponent(invite.email)}&next=${next}`}>
                {t('invitations.createAccount')}
              </Link>
            </Button>
          </div>
        )}
        {user && mismatch && (
          <FormAlert
            message={t('invitations.mismatch', { email: invite.email, current: user.email })}
          />
        )}
        {user && !mismatch && !user.email_verified && (
          <FormAlert message={t('invitations.verifyFirst')} />
        )}
        {user && !mismatch && user.email_verified && (
          <>
            <FormAlert error={accept.error} />
            <Button variant="primary" loading={accept.isPending} onClick={() => accept.mutate()}>
              {t('invitations.accept', { workspace: invite.workspace_name })}
            </Button>
          </>
        )}
      </div>
    </AuthLayout>
  )
}
