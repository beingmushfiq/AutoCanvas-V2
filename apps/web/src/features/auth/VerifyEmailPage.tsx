import { useQueryClient } from '@tanstack/react-query'
import { CircleCheck, TriangleAlert } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { clearHash, readHashParams } from '../../lib/hash.ts'
import { AuthLayout } from './AuthLayout.tsx'
import { meQueryKey, useCurrentUser } from './session.ts'

type State = 'verifying' | 'verified' | 'invalid'
type LinkParams = { id: string; hash: string; expires: number; signature: string }

/** Reads the verification parameters from the link fragment once, then clears the address bar. */
function readLink(): LinkParams | null {
  const p = readHashParams()
  const id = p.get('id')
  const hash = p.get('hash')
  const expires = Number(p.get('expires'))
  const signature = p.get('signature')
  clearHash()
  return id && hash && signature && Number.isFinite(expires) && expires > 0
    ? { id, hash, expires, signature }
    : null
}

export function VerifyEmailPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: user } = useCurrentUser()
  const [link] = useState(readLink)
  const [state, setState] = useState<State>(link ? 'verifying' : 'invalid')
  const started = useRef(false)

  useEffect(() => {
    if (!link || started.current) return // StrictMode runs effects twice in development
    started.current = true
    void (async () => {
      try {
        unwrap(
          await api.POST('/auth/email/verify/{userId}/{hash}', {
            params: {
              path: { userId: link.id, hash: link.hash },
              query: { expires: link.expires, signature: link.signature },
            },
          }),
        )
        setState('verified')
        await queryClient.invalidateQueries({ queryKey: meQueryKey })
      } catch {
        setState('invalid')
      }
    })()
  }, [link, queryClient])

  const nextAction = (
    <Button asChild variant={state === 'verified' ? 'primary' : 'secondary'}>
      <Link to={user ? '/' : '/sign-in'}>
        {user ? t('auth.verify.continue') : t('auth.signIn.link')}
      </Link>
    </Button>
  )

  return (
    <AuthLayout title={t('auth.verify.title')}>
      {state === 'verifying' && <LoadingState label={t('auth.verify.verifying')} />}
      {state === 'verified' && (
        <EmptyState
          icon={CircleCheck}
          title={t('auth.verify.successTitle')}
          body={user ? t('auth.verify.successSignedIn') : t('auth.verify.successSignedOut')}
          action={nextAction}
        />
      )}
      {state === 'invalid' && (
        <EmptyState
          icon={TriangleAlert}
          title={t('auth.verify.invalidTitle')}
          body={t('auth.verify.invalidBody')}
          action={nextAction}
        />
      )}
    </AuthLayout>
  )
}
