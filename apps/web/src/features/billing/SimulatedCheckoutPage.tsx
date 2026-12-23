import { useMutation, useQuery } from '@tanstack/react-query'
import { FlaskConical } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useNavigate, useParams } from 'react-router'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { money } from './billingApi.ts'

/**
 * The simulated gateway's hosted checkout (local development and tests). It stands in for the
 * provider's own page: paying here makes the simulated gateway send signed webhooks, which is
 * what actually changes the plan.
 */
export function SimulatedCheckoutPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('billing.sim.title'))
  const { sessionId = '' } = useParams()
  const { active } = useWorkspace()
  const navigate = useNavigate()
  const path = { params: { path: { workspaceId: active.id, sessionId } } }
  const session = useQuery({
    queryKey: ['workspaces', active.id, 'billing', 'simulated', sessionId],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/billing/simulated/checkout/{sessionId}', path),
      ).data,
  })
  const complete = useMutation({
    mutationFn: async (outcome: 'pay' | 'decline') =>
      unwrap(
        await api.POST(
          '/workspaces/{workspaceId}/billing/simulated/checkout/{sessionId}/complete',
          { ...path, body: { outcome } },
        ),
      ).data,
    onSuccess: (result) => {
      if (result.status === 'completed') void navigate('/billing?checkout=done')
    },
  })

  if (session.isPending) return <LoadingState />

  return (
    <div className="mx-auto flex w-full max-w-md flex-col gap-4 px-4 py-10">
      <div className="flex items-center gap-2 text-sm font-medium text-fg-muted">
        <FlaskConical aria-hidden className="size-4" />
        {t('billing.sim.badge')}
      </div>
      <h1 className="text-xl leading-7 font-semibold tracking-[-0.01em]">
        {t('billing.sim.title')}
      </h1>
      <FormAlert error={session.error ?? complete.error} />
      {session.data && (
        <div className="flex flex-col gap-4 rounded-card border border-border bg-surface p-5">
          <div>
            <p className="font-medium">{session.data.description}</p>
            <p className="text-2xl font-semibold tabular-nums">
              {money(session.data.amount, session.data.currency, i18n.language)}
            </p>
          </div>
          <Notice>{t('billing.sim.note')}</Notice>
          {complete.data?.status === 'open' && (
            <Notice tone="warning">{t('billing.sim.declined')}</Notice>
          )}
          {session.data.status === 'open' ? (
            <div className="flex flex-wrap gap-2">
              <Button
                variant="primary"
                loading={complete.isPending}
                onClick={() => complete.mutate('pay')}
              >
                {t('billing.sim.pay')}
              </Button>
              <Button variant="ghost" onClick={() => complete.mutate('decline')}>
                {t('billing.sim.decline')}
              </Button>
              <Button variant="ghost" onClick={() => void navigate('/billing?checkout=cancelled')}>
                {t('billing.sim.back')}
              </Button>
            </div>
          ) : (
            <Button onClick={() => void navigate('/billing')}>{t('billing.sim.finished')}</Button>
          )}
        </div>
      )}
    </div>
  )
}
