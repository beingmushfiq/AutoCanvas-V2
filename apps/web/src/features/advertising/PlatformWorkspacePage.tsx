import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Megaphone, RefreshCw } from 'lucide-react'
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

type NativeProvider = 'meta' | 'google' | 'tiktok' | 'linkedin'

const META_OBJECTIVES = [
  'OUTCOME_TRAFFIC',
  'OUTCOME_SALES',
  'OUTCOME_LEADS',
  'OUTCOME_AWARENESS',
  'OUTCOME_ENGAGEMENT',
  'OUTCOME_APP_PROMOTION',
] as const

const GOOGLE_CHANNELS = ['SEARCH', 'DISPLAY', 'PERFORMANCE_MAX', 'DEMAND_GEN', 'SHOPPING'] as const

const TIKTOK_OBJECTIVES = [
  'LEAD_GENERATION',
  'SALES',
  'APP_PROMOTION',
  'TRAFFIC',
  'VIDEO_VIEWS',
  'AWARENESS',
] as const

const LINKEDIN_OBJECTIVES = [
  'LEAD_GENERATION',
  'WEBSITE_VISITS',
  'BRAND_AWARENESS',
  'ENGAGEMENT',
  'WEBSITE_CONVERSIONS',
] as const

function objectivesFor(provider: NativeProvider): readonly string[] {
  switch (provider) {
    case 'meta':
      return META_OBJECTIVES
    case 'google':
      return GOOGLE_CHANNELS
    case 'tiktok':
      return TIKTOK_OBJECTIVES
    case 'linkedin':
      return LINKEDIN_OBJECTIVES
  }
}

function defaultCampaignType(provider: NativeProvider, objective: string): string {
  switch (provider) {
    case 'meta':
      return 'META_AUCTION'
    case 'google':
      return objective
    case 'tiktok':
      return 'SMART_PLUS'
    case 'linkedin':
      return 'SPONSORED_UPDATES'
  }
}

const SPECIAL_CATEGORIES = [
  'NONE',
  'CREDIT',
  'EMPLOYMENT',
  'HOUSING',
  'ISSUES_ELECTIONS_POLITICS',
] as const

function campaignTone(status: string): 'success' | 'warning' | 'danger' | 'info' {
  switch (status) {
    case 'active':
      return 'success'
    case 'unknown_outcome':
    case 'in_review':
      return 'warning'
    case 'rejected':
    case 'failed':
      return 'danger'
    default:
      return 'info'
  }
}

/**
 * Dedicated native workspace for Meta Ads (v27.0) or Google Ads (v26).
 * Preserves provider-specific campaign structures instead of flattening them.
 */
export function PlatformWorkspacePage({ provider }: { provider: NativeProvider }) {
  const { t } = useTranslation()
  const title = t(`advertising.workspace.${provider}.title`)
  useDocumentTitle(title)
  const { active } = useWorkspace()
  const qc = useQueryClient()

  const [selectedCampaignId, setSelectedCampaignId] = useState<string>('')
  const [accountId, setAccountId] = useState<string>('')
  const [name, setName] = useState('')
  const [objective, setObjective] = useState<string>(
    objectivesFor(provider)[0] ?? 'LEAD_GENERATION',
  )
  const [specialCategory, setSpecialCategory] = useState<string>('NONE')
  const [dailyBudget, setDailyBudget] = useState('')
  const [actionError, setActionError] = useState<unknown>(null)
  const [validationMsg, setValidationMsg] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const accountsQuery = useQuery({
    queryKey: ['advertising', active.id, 'accounts'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/accounts', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  const campaignsQuery = useQuery({
    queryKey: ['advertising', active.id, 'campaigns', provider],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/campaigns', {
          params: { path: { workspaceId: active.id }, query: { provider } },
        }),
      ).data,
  })

  const detailQuery = useQuery({
    queryKey: ['advertising', active.id, 'campaign', selectedCampaignId],
    enabled: selectedCampaignId !== '',
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/campaigns/{campaignId}', {
          params: { path: { workspaceId: active.id, campaignId: selectedCampaignId } },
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

  const providerAccounts = (accountsQuery.data ?? []).filter((a) => a.provider === provider)
  const effectiveAccountId = accountId || providerAccounts[0]?.id || ''

  async function onCreate(e: FormEvent) {
    e.preventDefault()
    if (!effectiveAccountId || !name.trim()) return
    setActionError(null)
    setValidationMsg(null)
    setBusy(true)
    try {
      const created = unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/campaigns', {
          params: { path: { workspaceId: active.id } },
          body: {
            account_id: effectiveAccountId,
            name: name.trim(),
            campaign_type: defaultCampaignType(provider, objective),
            objective,
            daily_budget_minor: dailyBudget.trim() === '' ? null : Number.parseInt(dailyBudget, 10),
            special_ad_categories: provider === 'meta' ? [specialCategory] : [],
          },
        }),
      )
      setName('')
      setDailyBudget('')
      setSelectedCampaignId(created.data.id)
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'campaigns', provider] })
    } catch (err) {
      setActionError(err)
    } finally {
      setBusy(false)
    }
  }

  async function runAction(
    kind: 'validate' | 'publish' | 'pause' | 'reconcile',
    campaignId: string,
  ) {
    setActionError(null)
    setValidationMsg(null)
    setBusy(true)
    try {
      if (kind === 'validate') {
        const res = unwrap(
          await api.POST('/workspaces/{workspaceId}/advertising/campaigns/{campaignId}/validate', {
            params: { path: { workspaceId: active.id, campaignId } },
          }),
        )
        setValidationMsg(
          res.data.valid
            ? t('advertising.workspace.validationOk')
            : res.data.errors.join(' · ') || t('advertising.workspace.validationFailed'),
        )
      } else if (kind === 'publish') {
        unwrap(
          await api.POST('/workspaces/{workspaceId}/advertising/campaigns/{campaignId}/publish', {
            params: { path: { workspaceId: active.id, campaignId } },
            body: { confirm_launch: true },
          }),
        )
      } else if (kind === 'pause') {
        unwrap(
          await api.POST('/workspaces/{workspaceId}/advertising/campaigns/{campaignId}/pause', {
            params: { path: { workspaceId: active.id, campaignId } },
          }),
        )
      } else {
        unwrap(
          await api.POST('/workspaces/{workspaceId}/advertising/campaigns/{campaignId}/reconcile', {
            params: { path: { workspaceId: active.id, campaignId } },
          }),
        )
      }
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'campaigns', provider] })
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'campaign', campaignId] })
    } catch (err) {
      setActionError(err)
    } finally {
      setBusy(false)
    }
  }

  async function syncAccount(id: string) {
    setActionError(null)
    setBusy(true)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/accounts/{accountId}/sync', {
          params: { path: { workspaceId: active.id, accountId: id } },
        }),
      )
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'campaigns', provider] })
    } catch (err) {
      setActionError(err)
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
      <PageHeader title={title} description={t(`advertising.workspace.${provider}.description`)} />

      <div className="mb-4">
        <Notice tone="info">{t(`advertising.workspace.${provider}.notice`)}</Notice>
      </div>

      {actionError ? (
        <div className="mb-4">
          <FormAlert error={actionError} />
        </div>
      ) : null}
      {validationMsg ? (
        <div className="mb-4">
          <Notice tone="info">{validationMsg}</Notice>
        </div>
      ) : null}

      <div className="grid gap-6 lg:grid-cols-3">
        <Card className="p-5 lg:col-span-1">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.workspace.createTitle')}</h2>
          {providerAccounts.length === 0 ? (
            <p className="text-sm text-fg-muted">{t('advertising.workspace.noAccount')}</p>
          ) : (
            <form onSubmit={(e) => void onCreate(e)} className="flex flex-col gap-3">
              <NativeSelect
                label={t('advertising.workspace.account')}
                value={effectiveAccountId}
                onChange={(e) => setAccountId(e.target.value)}
                options={providerAccounts.map((a) => ({
                  value: a.id,
                  label: `${a.name} (${a.currency})`,
                }))}
              />
              <TextField
                label={t('advertising.workspace.campaignName')}
                value={name}
                onChange={(e) => setName(e.target.value)}
                required
              />
              <NativeSelect
                label={
                  provider === 'google'
                    ? t('advertising.workspace.channelType')
                    : t('advertising.workspace.objective')
                }
                value={objective}
                onChange={(e) => setObjective(e.target.value)}
                options={objectivesFor(provider).map((v) => ({
                  value: v,
                  label: v,
                }))}
              />
              {provider === 'meta' ? (
                <NativeSelect
                  label={t('advertising.workspace.specialCategory')}
                  value={specialCategory}
                  onChange={(e) => setSpecialCategory(e.target.value)}
                  options={SPECIAL_CATEGORIES.map((v) => ({ value: v, label: v }))}
                />
              ) : null}
              <TextField
                label={t('advertising.workspace.dailyBudgetMinor')}
                value={dailyBudget}
                inputMode="numeric"
                onChange={(e) => setDailyBudget(e.target.value)}
              />
              <Button type="submit" disabled={busy}>
                {t('advertising.workspace.createPaused')}
              </Button>
              <Button
                type="button"
                variant="secondary"
                disabled={busy}
                onClick={() => void syncAccount(effectiveAccountId)}
                icon={<RefreshCw aria-hidden className="size-4" />}
              >
                {t('advertising.workspace.syncAccount')}
              </Button>
            </form>
          )}
        </Card>

        <div className="flex flex-col gap-4 lg:col-span-2">
          <Card className="p-5">
            <h2 className="mb-3 text-base font-semibold">
              {t('advertising.workspace.campaignsTitle')}
            </h2>
            {campaignsQuery.isPending ? (
              <LoadingState />
            ) : campaignsQuery.isError ? (
              <FormAlert error={campaignsQuery.error} />
            ) : campaignsQuery.data.length === 0 ? (
              <EmptyState
                icon={Megaphone}
                title={t('advertising.workspace.emptyTitle')}
                body={t('advertising.workspace.emptyBody')}
              />
            ) : (
              <ul className="divide-y divide-border">
                {campaignsQuery.data.map((c) => (
                  <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                    <button
                      type="button"
                      className="text-left"
                      onClick={() => setSelectedCampaignId(c.id)}
                      aria-label={c.name}
                    >
                      <div className="text-sm font-semibold">{c.name}</div>
                      <div className="text-xs text-fg-muted">
                        {c.campaign_type} · {c.objective} · {c.currency}
                        {c.daily_budget_minor !== null ? ` · ${c.daily_budget_minor}` : ''}
                      </div>
                    </button>
                    <div className="flex flex-wrap items-center gap-2">
                      <StatusBadge tone={campaignTone(c.status)}>{c.status}</StatusBadge>
                      <Button
                        variant="secondary"
                        disabled={busy}
                        onClick={() => void runAction('validate', c.id)}
                      >
                        {t('advertising.workspace.validate')}
                      </Button>
                      {c.status === 'unknown_outcome' ? (
                        <Button
                          variant="secondary"
                          disabled={busy}
                          onClick={() => void runAction('reconcile', c.id)}
                        >
                          {t('advertising.workspace.reconcile')}
                        </Button>
                      ) : c.status === 'active' ? (
                        <Button
                          variant="secondary"
                          disabled={busy}
                          onClick={() => void runAction('pause', c.id)}
                        >
                          {t('advertising.workspace.pause')}
                        </Button>
                      ) : (
                        <Button disabled={busy} onClick={() => void runAction('publish', c.id)}>
                          {t('advertising.workspace.launch')}
                        </Button>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Card>

          {selectedCampaignId && detailQuery.data ? (
            <Card className="p-5">
              <h3 className="mb-2 text-sm font-semibold">{detailQuery.data.name}</h3>
              {provider === 'meta' ? (
                <div>
                  <p className="mb-2 text-xs font-medium text-fg-muted">
                    {t('advertising.workspace.meta.adSets')}
                  </p>
                  {(detailQuery.data.ad_sets ?? []).length === 0 ? (
                    <p className="text-xs text-fg-muted">{t('advertising.workspace.noChildren')}</p>
                  ) : (
                    <ul className="space-y-1 text-sm">
                      {(detailQuery.data.ad_sets ?? []).map((item) => (
                        <li
                          key={item.id}
                          className="flex items-center justify-between rounded-control border border-border px-3 py-1.5"
                        >
                          <span>{item.name}</span>
                          <span className="text-xs text-fg-muted">{item.status}</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              ) : provider === 'linkedin' ? (
                <div>
                  <p className="mb-2 text-xs font-medium text-fg-muted">
                    {t('advertising.workspace.linkedin.campaignGroups')}
                  </p>
                  {(detailQuery.data.campaign_groups ?? []).length === 0 ? (
                    <p className="text-xs text-fg-muted">{t('advertising.workspace.noChildren')}</p>
                  ) : (
                    <ul className="space-y-1 text-sm">
                      {(detailQuery.data.campaign_groups ?? []).map((item) => (
                        <li
                          key={item.id}
                          className="flex items-center justify-between rounded-control border border-border px-3 py-1.5"
                        >
                          <span>{item.name}</span>
                          <span className="text-xs text-fg-muted">{item.status}</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              ) : detailQuery.data.campaign_type === 'PERFORMANCE_MAX' ? (
                <div>
                  <p className="mb-2 text-xs font-medium text-fg-muted">
                    {t('advertising.workspace.google.assetGroups')}
                  </p>
                  {(detailQuery.data.asset_groups ?? []).length === 0 ? (
                    <p className="text-xs text-fg-muted">{t('advertising.workspace.noChildren')}</p>
                  ) : (
                    <ul className="space-y-1 text-sm">
                      {(detailQuery.data.asset_groups ?? []).map((item) => (
                        <li
                          key={item.id}
                          className="flex items-center justify-between rounded-control border border-border px-3 py-1.5"
                        >
                          <span>{item.name}</span>
                          <span className="text-xs text-fg-muted">{item.status}</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              ) : (
                <div>
                  <p className="mb-2 text-xs font-medium text-fg-muted">
                    {t('advertising.workspace.google.adGroups')}
                  </p>
                  {(detailQuery.data.ad_groups ?? []).length === 0 ? (
                    <p className="text-xs text-fg-muted">{t('advertising.workspace.noChildren')}</p>
                  ) : (
                    <ul className="space-y-1 text-sm">
                      {(detailQuery.data.ad_groups ?? []).map((item) => (
                        <li
                          key={item.id}
                          className="flex items-center justify-between rounded-control border border-border px-3 py-1.5"
                        >
                          <span>{item.name}</span>
                          <span className="text-xs text-fg-muted">{item.status}</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              )}
            </Card>
          ) : null}
        </div>
      </div>
    </div>
  )
}
