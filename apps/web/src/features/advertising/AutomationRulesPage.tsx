import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Megaphone } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

/**
 * Advertising Rules & AI Optimization (/advertising/automation).
 * Dry-run by default; spend-increasing rules force approval; AI budget increases hard-blocked server-side.
 */
export function AutomationRulesPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('advertising.automation.title'))
  const { active } = useWorkspace()
  const qc = useQueryClient()

  const [name, setName] = useState('')
  const [scope, setScope] = useState<'workspace' | 'account' | 'campaign'>('workspace')
  const [trigger, setTrigger] = useState<
    'spend_threshold' | 'cpa_spike' | 'campaign_rejected' | 'tracking_failed' | 'ad_fatigue'
  >('spend_threshold')
  const [action, setAction] = useState<
    'notify' | 'pause_campaign' | 'request_creative' | 'increase_budget'
  >('notify')
  const [dryRunMsg, setDryRunMsg] = useState<string | null>(null)
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const rulesQuery = useQuery({
    queryKey: ['advertising', active.id, 'rules'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/rules', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  const recsQuery = useQuery({
    queryKey: ['advertising', active.id, 'recommendations'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/recommendations', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  if (!active.features.includes('advertising')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState
          icon={Megaphone}
          title={t('advertising.offTitle')}
          body={t('advertising.offBody')}
        />
      </div>
    )
  }

  async function onCreate(e: FormEvent) {
    e.preventDefault()
    if (!name.trim()) return
    setError(null)
    setDryRunMsg(null)
    setBusy(true)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/rules', {
          params: { path: { workspaceId: active.id } },
          body: { name: name.trim(), scope, trigger, action, dry_run: true, enabled: true },
        }),
      )
      setName('')
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'rules'] })
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  async function onDryRun(ruleId: string) {
    setError(null)
    setBusy(true)
    try {
      const res = unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/rules/{ruleId}/dry-run', {
          params: { path: { workspaceId: active.id, ruleId } },
        }),
      )
      setDryRunMsg(res.data.summary)
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <div className="mb-3">
        <Link
          to="/advertising"
          className="inline-flex items-center gap-1.5 text-sm font-medium text-fg-muted hover:text-fg"
        >
          <ArrowLeft aria-hidden className="size-4" />
          {t('advertising.workspace.back')}
        </Link>
      </div>
      <PageHeader
        title={t('advertising.automation.title')}
        description={t('advertising.automation.description')}
      />
      <div className="mb-4">
        <Notice tone="warning">{t('advertising.guardrails.aiHardBlockNotice')}</Notice>
      </div>
      {error ? (
        <div className="mb-4">
          <FormAlert error={error} />
        </div>
      ) : null}
      {dryRunMsg ? (
        <div className="mb-4">
          <Notice tone="info">{dryRunMsg}</Notice>
        </div>
      ) : null}

      <div className="grid gap-6 lg:grid-cols-3">
        <Card className="p-5 lg:col-span-1">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.automation.formTitle')}</h2>
          <form onSubmit={(e) => void onCreate(e)} className="flex flex-col gap-3">
            <TextField
              label={t('advertising.automation.name')}
              value={name}
              onChange={(e) => setName(e.target.value)}
              required
            />
            <NativeSelect
              label={t('advertising.guardrails.scope')}
              value={scope}
              onChange={(e) => setScope(e.target.value as typeof scope)}
              options={[
                { value: 'workspace', label: 'workspace' },
                { value: 'account', label: 'account' },
                { value: 'campaign', label: 'campaign' },
              ]}
            />
            <NativeSelect
              label={t('advertising.automation.trigger')}
              value={trigger}
              onChange={(e) => setTrigger(e.target.value as typeof trigger)}
              options={[
                { value: 'spend_threshold', label: 'spend_threshold' },
                { value: 'cpa_spike', label: 'cpa_spike' },
                { value: 'campaign_rejected', label: 'campaign_rejected' },
                { value: 'tracking_failed', label: 'tracking_failed' },
                { value: 'ad_fatigue', label: 'ad_fatigue' },
              ]}
            />
            <NativeSelect
              label={t('advertising.automation.action')}
              value={action}
              onChange={(e) => setAction(e.target.value as typeof action)}
              options={[
                { value: 'notify', label: 'notify' },
                { value: 'pause_campaign', label: 'pause_campaign' },
                { value: 'request_creative', label: 'request_creative' },
                { value: 'increase_budget', label: 'increase_budget (approval required)' },
              ]}
            />
            <Button type="submit" disabled={busy}>
              {t('advertising.automation.create')}
            </Button>
          </form>
        </Card>

        <div className="flex flex-col gap-4 lg:col-span-2">
          <Card className="p-5">
            <h2 className="mb-3 text-base font-semibold">
              {t('advertising.automation.rulesTitle')}
            </h2>
            {rulesQuery.isPending ? (
              <LoadingState />
            ) : rulesQuery.isError ? (
              <FormAlert error={rulesQuery.error} />
            ) : rulesQuery.data.length === 0 ? (
              <EmptyState
                icon={Megaphone}
                title={t('advertising.automation.emptyRulesTitle')}
                body={t('advertising.automation.emptyRulesBody')}
              />
            ) : (
              <ul className="divide-y divide-border text-sm">
                {rulesQuery.data.map((r) => (
                  <li
                    key={r.id}
                    className="flex flex-wrap items-center justify-between gap-2 py-2.5"
                  >
                    <div>
                      <div className="font-semibold">{r.name}</div>
                      <div className="text-xs text-fg-muted">
                        {r.trigger} → {r.action}
                        {r.requires_approval ? ' · Approval required' : ''}
                      </div>
                    </div>
                    <Button variant="secondary" disabled={busy} onClick={() => void onDryRun(r.id)}>
                      {t('advertising.automation.dryRun')}
                    </Button>
                  </li>
                ))}
              </ul>
            )}
          </Card>

          <Card className="p-5">
            <h2 className="mb-3 text-base font-semibold">
              {t('advertising.automation.recsTitle')}
            </h2>
            {recsQuery.isPending ? (
              <LoadingState />
            ) : recsQuery.isError ? (
              <FormAlert error={recsQuery.error} />
            ) : recsQuery.data.length === 0 ? (
              <EmptyState
                icon={Megaphone}
                title={t('advertising.automation.emptyRecsTitle')}
                body={t('advertising.automation.emptyRecsBody')}
              />
            ) : (
              <ul className="divide-y divide-border text-sm">
                {recsQuery.data.map((rec) => (
                  <li key={rec.id} className="py-2.5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-semibold">{rec.title}</span>
                      <StatusBadge tone={rec.status === 'blocked' ? 'danger' : 'info'}>
                        {rec.status}
                      </StatusBadge>
                    </div>
                    <p className="mt-1 text-xs text-fg-muted">{rec.evidence}</p>
                    <p className="mt-0.5 text-xs text-fg-muted">
                      Confidence: {rec.confidence} · Risk: {rec.risk}
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </div>
      </div>
    </div>
  )
}
