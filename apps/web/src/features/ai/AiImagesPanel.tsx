import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Image as ImageIcon } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { aiKeys, useAiImageProviders, useAiImages, type AiImageJobRequest } from './aiApi.ts'

type Size = AiImageJobRequest['size']
type Mode = AiImageJobRequest['billing_mode']

/** AI Studio — Image generation tab (E08-08). */
export function AiImagesPanel() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { active, can } = useWorkspace()
  const { brands, active: activeBrand } = useActiveBrand()
  const providers = useAiImageProviders(active.id, can('content.create'))
  const jobs = useAiImages(active.id)

  const [brandChoice, setBrandId] = useState('')
  const brandId = brandChoice || activeBrand?.id || brands[0]?.id || ''
  const [prompt, setPrompt] = useState('')
  const [size, setSize] = useState<Size>('1024x1024')
  const [provider, setProvider] = useState('')
  const [mode, setMode] = useState<Mode>('auto')

  const providerList = providers.data ?? []
  const chosen =
    providerList.find((p) => p.key === provider) ??
    providerList.find((p) => p.managed.available) ??
    providerList[0]
  const list = jobs.data ?? []
  const running = list.filter((g) => g.status === 'queued' || g.status === 'running').length

  useEffect(() => {
    if (running === 0) void queryClient.invalidateQueries({ queryKey: aiKeys.credits(active.id) })
  }, [running, queryClient, active.id])

  const generate = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/ai/images', {
          params: {
            path: { workspaceId: active.id },
            header: { 'Idempotency-Key': crypto.randomUUID() },
          },
          body: {
            brand_id: brandId,
            prompt,
            size,
            provider: chosen?.key ?? '',
            billing_mode: mode,
          },
        }),
      ).data,
    onSuccess: async () => {
      setPrompt('')
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: aiKeys.images(active.id) }),
        queryClient.invalidateQueries({ queryKey: aiKeys.credits(active.id) }),
      ])
    },
  })

  const reason = !brandId
    ? t('content.chooseBrand')
    : prompt.trim().length < 3
      ? t('ai.images.needPrompt')
      : !can('content.create')
        ? t('ai.noPermission')
        : undefined

  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (!reason) generate.mutate()
  }

  return (
    <div className="grid gap-6 lg:grid-cols-[24rem_minmax(0,1fr)]">
      <Card title={t('ai.images.generate')}>
        <form onSubmit={submit} className="flex flex-col gap-4">
          <NativeSelect
            label={t('content.brand')}
            value={brandId}
            onChange={(e) => setBrandId(e.target.value)}
            options={[
              { value: '', label: t('content.chooseBrand') },
              ...brands.map((b) => ({ value: b.id, label: b.name })),
            ]}
          />
          <TextArea
            label={t('ai.images.prompt')}
            hint={t('ai.images.promptHint')}
            rows={4}
            value={prompt}
            onChange={(e) => setPrompt(e.target.value)}
            maxLength={2000}
          />
          <NativeSelect
            label={t('ai.images.size')}
            value={size}
            onChange={(e) => setSize(e.target.value as Size)}
            options={['1024x1024', '1024x1536', '1536x1024'].map((s) => ({
              value: s,
              label: s,
            }))}
          />
          <NativeSelect
            label={t('ai.provider')}
            value={chosen?.key ?? ''}
            onChange={(e) => setProvider(e.target.value)}
            options={providerList.map((p) => ({
              value: p.key,
              label: p.is_simulated
                ? t('ai.simulatedOption', { name: p.name })
                : `${p.name}${p.model ? ` · ${p.model}` : ''}`,
            }))}
          />
          <NativeSelect
            label={t('ai.payWith')}
            value={mode}
            onChange={(e) => setMode(e.target.value as Mode)}
            options={(['auto', 'managed', 'byok'] as const).map((m) => ({
              value: m,
              label: t(`ai.mode.${m}`),
            }))}
          />
          {chosen?.managed.available && chosen.credits_per_image !== null && (
            <p className="text-xs text-fg-muted">
              {t('ai.images.credits', { count: chosen.credits_per_image })}
            </p>
          )}
          {chosen?.price && (
            <p className="text-xs text-fg-muted">
              {t('ai.images.price', {
                usd: (chosen.price.usd_per_image_micros / 1_000_000).toFixed(3),
                date: chosen.price.verified_at,
              })}
            </p>
          )}
          {chosen && !chosen.managed.available && chosen.managed.reason && (
            <p className="text-xs text-fg-muted">{chosen.managed.reason}</p>
          )}
          <FormAlert error={generate.error} />
          <Button
            type="submit"
            variant="primary"
            icon={<ImageIcon aria-hidden className="size-4" />}
            loading={generate.isPending}
            unavailableReason={reason}
          >
            {t('ai.images.generate')}
          </Button>
        </form>
      </Card>

      <div className="flex min-w-0 flex-col gap-4">
        {list.length === 0 ? (
          <EmptyState
            icon={ImageIcon}
            title={t('ai.images.emptyTitle')}
            body={t('ai.images.emptyBody')}
          />
        ) : (
          <ul className="grid gap-4 sm:grid-cols-2">
            {list.map((job) => (
              <li key={job.id}>
                <Card title={job.brand.name}>
                  <div className="flex flex-col gap-3">
                    <div className="flex items-center justify-between gap-2">
                      <StatusBadge
                        tone={
                          job.status === 'completed'
                            ? 'success'
                            : job.status === 'failed'
                              ? 'danger'
                              : 'pending'
                        }
                      >
                        {t(`ai.images.status.${job.status}`)}
                      </StatusBadge>
                      {job.is_simulated && (
                        <span className="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">
                          {t('feed.simulated')}
                        </span>
                      )}
                    </div>
                    {job.thumbnail_url ? (
                      <img
                        src={job.thumbnail_url}
                        alt={job.prompt}
                        className="aspect-square w-full rounded-control border border-border object-cover"
                      />
                    ) : job.media_status === 'processing' ? (
                      <p className="text-xs text-fg-muted">{t('ai.images.processing')}</p>
                    ) : null}
                    <p className="line-clamp-3 text-sm">{job.prompt}</p>
                    <p className="text-xs text-fg-muted">
                      {t('ai.images.disclosure')}: {job.disclosure} · {job.size}
                    </p>
                    {job.error && <p className="text-xs text-danger">{job.error.message}</p>}
                    {job.media_asset_id && (
                      <Button asChild size="sm">
                        <Link to="/library?tab=media">{t('ai.images.openLibrary')}</Link>
                      </Button>
                    )}
                  </div>
                </Card>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}
