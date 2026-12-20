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

export function AudiencesPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('advertising.audiences.title'))
  const { active } = useWorkspace()
  const qc = useQueryClient()

  const [provider, setProvider] = useState<'meta' | 'google' | 'tiktok' | 'linkedin'>('meta')
  const [name, setName] = useState('')
  const [type, setType] = useState<
    'saved' | 'custom' | 'lookalike' | 'matched' | 'exclusion' | 'retargeting' | 'customer_list'
  >('saved')
  const [consentBasis, setConsentBasis] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const listQuery = useQuery({
    queryKey: ['advertising', active.id, 'audiences'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/audiences', {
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

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/audiences', {
          params: { path: { workspaceId: active.id } },
          body: {
            provider,
            name: name.trim(),
            audience_type: type,
            consent_basis: consentBasis.trim() || null,
          },
        }),
      )
      setName('')
      setConsentBasis('')
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'audiences'] })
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
        title={t('advertising.audiences.title')}
        description={t('advertising.audiences.description')}
      />
      <div className="mb-4">
        <Notice tone="info">{t('advertising.audiences.notice')}</Notice>
      </div>
      {error ? (
        <div className="mb-4">
          <FormAlert error={error} />
        </div>
      ) : null}
      <div className="grid gap-6 lg:grid-cols-3">
        <Card className="p-5 lg:col-span-1">
          <form onSubmit={(e) => void onSubmit(e)} className="flex flex-col gap-3">
            <NativeSelect
              label={t('advertising.creatives.provider')}
              value={provider}
              onChange={(e) => setProvider(e.target.value as typeof provider)}
              options={[
                { value: 'meta', label: 'Meta Ads' },
                { value: 'google', label: 'Google Ads' },
                { value: 'tiktok', label: 'TikTok Ads' },
                { value: 'linkedin', label: 'LinkedIn Ads' },
              ]}
            />
            <TextField
              label={t('advertising.audiences.name')}
              value={name}
              onChange={(e) => setName(e.target.value)}
              required
            />
            <NativeSelect
              label={t('advertising.audiences.type')}
              value={type}
              onChange={(e) => setType(e.target.value as typeof type)}
              options={[
                { value: 'saved', label: 'saved' },
                { value: 'custom', label: 'custom' },
                { value: 'lookalike', label: 'lookalike' },
                { value: 'matched', label: 'matched' },
                { value: 'exclusion', label: 'exclusion' },
                { value: 'retargeting', label: 'retargeting' },
                { value: 'customer_list', label: 'customer_list' },
              ]}
            />
            <TextField
              label={t('advertising.audiences.consentBasis')}
              value={consentBasis}
              onChange={(e) => setConsentBasis(e.target.value)}
            />
            <Button type="submit" disabled={busy}>
              {t('advertising.audiences.create')}
            </Button>
          </form>
        </Card>
        <Card className="p-5 lg:col-span-2">
          {listQuery.isPending ? (
            <LoadingState />
          ) : listQuery.isError ? (
            <FormAlert error={listQuery.error} />
          ) : listQuery.data.length === 0 ? (
            <EmptyState
              icon={Megaphone}
              title={t('advertising.audiences.emptyTitle')}
              body={t('advertising.audiences.emptyBody')}
            />
          ) : (
            <ul className="divide-y divide-border text-sm">
              {listQuery.data.map((a) => (
                <li key={a.id} className="flex items-center justify-between gap-2 py-2.5">
                  <div>
                    <div className="font-semibold">{a.name}</div>
                    <div className="text-xs text-fg-muted">
                      {a.provider.toUpperCase()} · {a.audience_type}
                    </div>
                  </div>
                  <StatusBadge tone="success">{a.status}</StatusBadge>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </div>
  )
}

export function ConversionTrackingPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('advertising.tracking.title'))
  const { active } = useWorkspace()
  const qc = useQueryClient()

  const [provider, setProvider] = useState<'meta' | 'google' | 'tiktok' | 'linkedin'>('meta')
  const [integrationType, setIntegrationType] = useState<
    'meta_pixel_capi' | 'google_data_manager' | 'tiktok_events_api' | 'linkedin_insight_capi'
  >('meta_pixel_capi')
  const [tagId, setTagId] = useState('')
  const [baseUrl, setBaseUrl] = useState('')
  const [utmCampaign, setUtmCampaign] = useState('')
  const [taggedUrl, setTaggedUrl] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const listQuery = useQuery({
    queryKey: ['advertising', active.id, 'tracking'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/tracking', {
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
    setError(null)
    setBusy(true)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/tracking', {
          params: { path: { workspaceId: active.id } },
          body: {
            provider,
            integration_type: integrationType,
            external_tag_id: tagId.trim(),
            consent_required: true,
          },
        }),
      )
      setTagId('')
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'tracking'] })
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  async function onBuildUtm(e: FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      const res = unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/tracking/utm', {
          params: { path: { workspaceId: active.id } },
          body: {
            base_url: baseUrl.trim(),
            utm_source: provider,
            utm_medium: 'paid_social',
            utm_campaign: utmCampaign.trim(),
          },
        }),
      )
      setTaggedUrl(res.data.url)
    } catch (err) {
      setError(err)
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
        title={t('advertising.tracking.title')}
        description={t('advertising.tracking.description')}
      />
      <div className="mb-4">
        <Notice tone="info">{t('advertising.tracking.privacyNotice')}</Notice>
      </div>
      {error ? (
        <div className="mb-4">
          <FormAlert error={error} />
        </div>
      ) : null}

      <div className="grid gap-6 lg:grid-cols-2">
        <Card className="p-5">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.tracking.addTitle')}</h2>
          <form onSubmit={(e) => void onCreate(e)} className="flex flex-col gap-3">
            <NativeSelect
              label={t('advertising.creatives.provider')}
              value={provider}
              onChange={(e) => setProvider(e.target.value as typeof provider)}
              options={[
                { value: 'meta', label: 'Meta Ads' },
                { value: 'google', label: 'Google Ads' },
                { value: 'tiktok', label: 'TikTok Ads' },
                { value: 'linkedin', label: 'LinkedIn Ads' },
              ]}
            />
            <NativeSelect
              label={t('advertising.tracking.type')}
              value={integrationType}
              onChange={(e) => setIntegrationType(e.target.value as typeof integrationType)}
              options={[
                { value: 'meta_pixel_capi', label: 'Meta Pixel / CAPI' },
                { value: 'google_data_manager', label: 'Google Data Manager API' },
                { value: 'tiktok_events_api', label: 'TikTok Pixel / Events API' },
                { value: 'linkedin_insight_capi', label: 'LinkedIn Insight Tag / CAPI' },
              ]}
            />
            <TextField
              label={t('advertising.tracking.tagId')}
              value={tagId}
              onChange={(e) => setTagId(e.target.value)}
              required
            />
            <Button type="submit" disabled={busy}>
              {t('advertising.tracking.save')}
            </Button>
          </form>
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.tracking.utmTitle')}</h2>
          <form onSubmit={(e) => void onBuildUtm(e)} className="flex flex-col gap-3">
            <TextField
              label={t('advertising.tracking.baseUrl')}
              value={baseUrl}
              placeholder="https://example.com"
              onChange={(e) => setBaseUrl(e.target.value)}
              required
            />
            <TextField
              label={t('advertising.tracking.utmCampaign')}
              value={utmCampaign}
              onChange={(e) => setUtmCampaign(e.target.value)}
              required
            />
            <Button type="submit" variant="secondary">
              {t('advertising.tracking.buildUtm')}
            </Button>
            {taggedUrl ? <p className="break-all font-mono text-xs">{taggedUrl}</p> : null}
          </form>
        </Card>

        <Card className="p-5 lg:col-span-2">
          {listQuery.isPending ? (
            <LoadingState />
          ) : listQuery.isError ? (
            <FormAlert error={listQuery.error} />
          ) : listQuery.data.length === 0 ? (
            <EmptyState
              icon={Megaphone}
              title={t('advertising.tracking.emptyTitle')}
              body={t('advertising.tracking.emptyBody')}
            />
          ) : (
            <ul className="divide-y divide-border text-sm">
              {listQuery.data.map((item) => (
                <li key={item.id} className="flex items-center justify-between gap-2 py-2.5">
                  <div>
                    <div className="font-semibold">
                      {item.provider.toUpperCase()} · {item.integration_type}
                    </div>
                    <div className="font-mono text-xs text-fg-muted">{item.external_tag_id}</div>
                  </div>
                  <StatusBadge tone="success">{item.status}</StatusBadge>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </div>
  )
}

export function AdLeadsPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('advertising.leads.title'))
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const listQuery = useQuery({
    queryKey: ['advertising', active.id, 'leads'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/leads', {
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

  async function syncCrm(leadId: string) {
    setError(null)
    setBusy(true)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/leads/{leadId}/sync-crm', {
          params: { path: { workspaceId: active.id, leadId } },
        }),
      )
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'leads'] })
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
        title={t('advertising.leads.title')}
        description={t('advertising.leads.description')}
      />
      <div className="mb-4">
        <Notice tone="info">{t('advertising.leads.linkedInNotice')}</Notice>
      </div>
      {error ? (
        <div className="mb-4">
          <FormAlert error={error} />
        </div>
      ) : null}
      <Card className="p-5">
        {listQuery.isPending ? (
          <LoadingState />
        ) : listQuery.isError ? (
          <FormAlert error={listQuery.error} />
        ) : listQuery.data.length === 0 ? (
          <EmptyState
            icon={Megaphone}
            title={t('advertising.leads.emptyTitle')}
            body={t('advertising.leads.emptyBody')}
          />
        ) : (
          <ul className="divide-y divide-border text-sm">
            {listQuery.data.map((lead) => (
              <li
                key={lead.id}
                className="flex flex-wrap items-center justify-between gap-2 py-2.5"
              >
                <div>
                  <div className="font-semibold">{lead.full_name}</div>
                  <div className="text-xs text-fg-muted">
                    {lead.provider.toUpperCase()}
                    {lead.form_name ? ` · ${lead.form_name}` : ''}
                    {lead.crm_contact_id ? ' · Synced to CRM' : ''}
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge tone="info">{lead.status}</StatusBadge>
                  {!lead.crm_contact_id ? (
                    <Button
                      variant="secondary"
                      disabled={busy}
                      onClick={() => void syncCrm(lead.id)}
                    >
                      {t('advertising.leads.syncCrm')}
                    </Button>
                  ) : null}
                </div>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  )
}
