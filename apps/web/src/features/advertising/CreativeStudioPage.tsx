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
 * Ad Creative Studio (/advertising/creatives).
 * Distinguishes independent dark ads from promoted organic posts and labels all previews as estimated.
 */
export function CreativeStudioPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('advertising.creatives.title'))
  const { active } = useWorkspace()
  const qc = useQueryClient()

  const [provider, setProvider] = useState<'meta' | 'google' | 'tiktok' | 'linkedin'>('meta')
  const [format, setFormat] = useState<
    'image' | 'video' | 'carousel' | 'search_rsa' | 'document' | 'spark_ad'
  >('image')
  const [headline, setHeadline] = useState('')
  const [primaryText, setPrimaryText] = useState('')
  const [destinationUrl, setDestinationUrl] = useState('')
  const [aspectRatio, setAspectRatio] = useState('1:1')
  const [previewCreativeId, setPreviewCreativeId] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const listQuery = useQuery({
    queryKey: ['advertising', active.id, 'creatives'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/creatives', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  const previewsQuery = useQuery({
    queryKey: ['advertising', active.id, 'creative-previews', previewCreativeId],
    enabled: previewCreativeId !== '',
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/creatives/{creativeId}/previews', {
          params: { path: { workspaceId: active.id, creativeId: previewCreativeId } },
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
    if (!headline.trim()) return
    setError(null)
    setBusy(true)
    try {
      const created = unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/creatives', {
          params: { path: { workspaceId: active.id } },
          body: {
            provider,
            format,
            headline: headline.trim(),
            primary_text: primaryText.trim() || null,
            destination_url: destinationUrl.trim() || null,
            aspect_ratio: aspectRatio.trim() || null,
          },
        }),
      )
      setHeadline('')
      setPrimaryText('')
      setPreviewCreativeId(created.data.id)
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'creatives'] })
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
        title={t('advertising.creatives.title')}
        description={t('advertising.creatives.description')}
      />
      <div className="mb-4">
        <Notice tone="info">{t('advertising.creatives.disclaimer')}</Notice>
      </div>
      {error ? (
        <div className="mb-4">
          <FormAlert error={error} />
        </div>
      ) : null}

      <div className="grid gap-6 lg:grid-cols-3">
        <Card className="p-5 lg:col-span-1">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.creatives.createTitle')}</h2>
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
            <NativeSelect
              label={t('advertising.creatives.format')}
              value={format}
              onChange={(e) => setFormat(e.target.value as typeof format)}
              options={[
                { value: 'image', label: 'image' },
                { value: 'video', label: 'video' },
                { value: 'carousel', label: 'carousel' },
                { value: 'search_rsa', label: 'search_rsa' },
                { value: 'document', label: 'document' },
                { value: 'spark_ad', label: 'spark_ad' },
              ]}
            />
            <TextField
              label={t('advertising.creatives.headline')}
              value={headline}
              onChange={(e) => setHeadline(e.target.value)}
              required
            />
            <TextField
              label={t('advertising.creatives.primaryText')}
              value={primaryText}
              onChange={(e) => setPrimaryText(e.target.value)}
            />
            <TextField
              label={t('advertising.creatives.destinationUrl')}
              value={destinationUrl}
              placeholder="https://example.com"
              onChange={(e) => setDestinationUrl(e.target.value)}
            />
            <TextField
              label={t('advertising.creatives.aspectRatio')}
              value={aspectRatio}
              onChange={(e) => setAspectRatio(e.target.value)}
            />
            <Button type="submit" disabled={busy}>
              {t('advertising.creatives.save')}
            </Button>
          </form>
        </Card>

        <div className="flex flex-col gap-4 lg:col-span-2">
          <Card className="p-5">
            <h2 className="mb-3 text-base font-semibold">{t('advertising.creatives.listTitle')}</h2>
            {listQuery.isPending ? (
              <LoadingState />
            ) : listQuery.isError ? (
              <FormAlert error={listQuery.error} />
            ) : listQuery.data.length === 0 ? (
              <EmptyState
                icon={Megaphone}
                title={t('advertising.creatives.emptyTitle')}
                body={t('advertising.creatives.emptyBody')}
              />
            ) : (
              <ul className="divide-y divide-border">
                {listQuery.data.map((c) => (
                  <li key={c.id} className="flex flex-col gap-1.5 py-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <div className="text-sm font-semibold">{c.headline}</div>
                        <div className="text-xs text-fg-muted">
                          {c.provider.toUpperCase()} · {c.format} · {c.origin}
                        </div>
                      </div>
                      <div className="flex items-center gap-2">
                        <StatusBadge tone={c.validation_status === 'valid' ? 'success' : 'warning'}>
                          {c.validation_status}
                        </StatusBadge>
                        <Button variant="secondary" onClick={() => setPreviewCreativeId(c.id)}>
                          {t('advertising.creatives.preview')}
                        </Button>
                      </div>
                    </div>
                    {c.validation_errors && c.validation_errors.length > 0 ? (
                      <ul className="list-disc pl-5 text-xs text-danger">
                        {c.validation_errors.map((err) => (
                          <li key={err}>{err}</li>
                        ))}
                      </ul>
                    ) : null}
                    {c.validation_warnings && c.validation_warnings.length > 0 ? (
                      <ul className="list-disc pl-5 text-xs text-warning">
                        {c.validation_warnings.map((w) => (
                          <li key={w}>{w}</li>
                        ))}
                      </ul>
                    ) : null}
                  </li>
                ))}
              </ul>
            )}
          </Card>

          {previewCreativeId && previewsQuery.data ? (
            <Card className="p-5">
              <h3 className="mb-3 text-sm font-semibold">
                {t('advertising.creatives.estimatedPreviews')}
              </h3>
              <div className="grid gap-3 md:grid-cols-2">
                {previewsQuery.data.map((pv) => (
                  <div
                    key={pv.placement}
                    className="rounded-control border border-border p-3 text-sm"
                  >
                    <div className="mb-1 flex items-center justify-between gap-2">
                      <span className="font-semibold">{pv.placement}</span>
                      <span className="text-xs text-fg-muted">{pv.aspect_ratio}</span>
                    </div>
                    <p className="text-xs text-warning">{pv.disclaimer}</p>
                    <p className="mt-2 font-medium">{pv.headline}</p>
                    {pv.primary_text ? (
                      <p className="text-xs text-fg-muted">{pv.primary_text}</p>
                    ) : null}
                  </div>
                ))}
              </div>
            </Card>
          ) : null}
        </div>
      </div>
    </div>
  )
}
