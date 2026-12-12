import { useMutation } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useSignedInUser } from '../auth/session.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

/** Persistent account prompts: unverified email and missing two-factor where it is required. */
export function AccountBanners() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const { active } = useWorkspace()
  const resend = useMutation({
    mutationFn: async () => unwrap(await api.POST('/auth/email/verification-notification')),
  })

  return (
    <>
      {!user.email_verified && (
        <Notice
          tone="warning"
          action={
            resend.isSuccess ? (
              <span className="text-sm text-fg-muted">{t('account.verifySent')}</span>
            ) : (
              <Button size="sm" loading={resend.isPending} onClick={() => resend.mutate()}>
                {t('account.resendVerification')}
              </Button>
            )
          }
        >
          {t('account.verifyBanner', { email: user.email })}
        </Notice>
      )}
      {!active.membership.mfa_satisfied && (
        <Notice
          tone="warning"
          action={
            <Button asChild size="sm" variant="primary">
              <Link to="/settings?tab=security">{t('account.setUpTwoFactor')}</Link>
            </Button>
          }
        >
          {t('account.mfaBanner', { workspace: active.name })}
        </Notice>
      )}
    </>
  )
}
