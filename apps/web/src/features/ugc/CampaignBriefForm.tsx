import { Plus, Sparkles, X } from 'lucide-react'
import { useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { aiKeys, useAiGenerations, useAiProviders } from '../ai/aiApi.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useUgcAction, useUgcCatalog, type Campaign, type CampaignInput } from './ugcApi.ts'

type Spec = NonNullable<CampaignInput['deliverables']>[number]

const FIELDS = [
  'objective',
  'audience',
  'product',
  'deliverables',
  'budget',
  'deadline',
  'rights_channels',
  'rights_territories',
  'rights_term_days',
] as const
const isField = (k: string): k is (typeof FIELDS)[number] =>
  (FIELDS as readonly string[]).includes(k)

const lines = (s: string) =>
  s
    .split('\n')
    .map((x) => x.trim())
    .filter(Boolean)
const words = (s: string) =>
  s
    .split(',')
    .map((x) => x.trim())
    .filter(Boolean)

/** The campaign brief: what to make, for whom, by when, for how much, and the rights expected. */
export function CampaignBriefForm({ campaign }: { campaign: Campaign | null }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const navigate = useNavigate()
  const { brands } = useActiveBrand()
  const catalog = useUgcCatalog(active.id)
  const action = useUgcAction(active.id)
  const r = campaign?.rights
  const [f, setF] = useState({
    brand_id: campaign?.brand.id ?? brands[0]?.id ?? '',
    name: campaign?.name ?? '',
    objective: campaign?.objective ?? '',
    audience: campaign?.audience ?? '',
    product: campaign?.product ?? '',
    key_messages: campaign?.key_messages.join('\n') ?? '',
    platforms: campaign?.platforms.join(', ') ?? '',
    creator_brief: campaign?.creator_brief ?? '',
    budget: campaign?.budget != null ? String(campaign.budget / 100) : '',
    currency: campaign?.currency ?? active.currency,
    deadline: campaign?.deadline ?? '',
    channels: r?.channels ?? [],
    territories: (r?.territories ?? ['worldwide']).join(', '),
    term_days: String(r?.term_days ?? 365),
    paid_usage: r?.paid_usage ?? false,
    exclusivity_days: String(r?.exclusivity_days ?? 0),
    edits_allowed: r?.edits_allowed ?? true,
  })
  const [specs, setSpecs] = useState<Spec[]>(
    campaign?.deliverables ?? [
      { kind: 'video', quantity: 1, duration_seconds: 30, aspect_ratio: '9:16' },
    ],
  )
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => ({ ...x, [k]: v }))
  const brandId = f.brand_id || brands[0]?.id || ''

  const body = (): CampaignInput => ({
    brand_id: brandId,
    name: f.name,
    objective: f.objective || null,
    audience: f.audience || null,
    product: f.product || null,
    key_messages: lines(f.key_messages),
    platforms: words(f.platforms),
    deliverables: specs,
    creator_brief: f.creator_brief || null,
    budget: f.budget === '' ? null : Math.round(Number(f.budget) * 100),
    currency: f.currency,
    deadline: f.deadline || null,
    rights: {
      channels: f.channels,
      territories: words(f.territories),
      term_days: Number(f.term_days) || 0,
      paid_usage: f.paid_usage,
      exclusivity_days: Number(f.exclusivity_days) || 0,
      edits_allowed: f.edits_allowed,
    },
  })
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        campaign
          ? unwrap(
              await api.PATCH('/workspaces/{workspaceId}/ugc/campaigns/{campaignId}', {
                params: { path: { workspaceId: active.id, campaignId: campaign.id } },
                body: body(),
              }),
            ).data
          : unwrap(
              await api.POST('/workspaces/{workspaceId}/ugc/campaigns', {
                params: { path: { workspaceId: active.id } },
                body: body(),
              }),
            ).data,
      {
        onSuccess: (c) => !campaign && void navigate(`/ugc-studio/campaigns/${(c as Campaign).id}`),
      },
    )
  }
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const fieldLabel = (m: string) => {
    const k = m.replace('rights.', 'rights_')
    return isField(k) ? t(`ugc.brief.fields.${k}`) : m
  }
  const missing =
    action.error instanceof ApiError && Array.isArray(action.error.details.missing)
      ? (action.error.details.missing as string[])
      : (campaign?.missing ?? [])

  return (
    <form noValidate onSubmit={submit} className="flex flex-col gap-5">
      {missing.length > 0 && campaign && (
        <Notice tone={campaign.status === 'draft' ? 'info' : 'warning'}>
          {t('ugc.brief.missing', {
            fields: missing.map(fieldLabel).join(', '),
          })}
        </Notice>
      )}
      <Card title={t('ugc.brief.basics')}>
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('ugc.brief.name')}
            value={f.name}
            maxLength={120}
            onChange={(e) => set('name', e.target.value)}
            error={errors.name?.[0]}
          />
          <NativeSelect
            label={t('content.brand')}
            value={brandId}
            onChange={(e) => set('brand_id', e.target.value)}
            options={brands.map((b) => ({ value: b.id, label: b.name }))}
          />
        </div>
        <div className="mt-3 flex flex-col gap-3">
          <TextArea
            label={t('ugc.brief.objective')}
            rows={2}
            value={f.objective}
            onChange={(e) => set('objective', e.target.value)}
          />
          <TextArea
            label={t('ugc.brief.audience')}
            rows={2}
            value={f.audience}
            onChange={(e) => set('audience', e.target.value)}
          />
          <TextArea
            label={t('ugc.brief.product')}
            rows={2}
            value={f.product}
            onChange={(e) => set('product', e.target.value)}
          />
          <TextArea
            label={t('ugc.brief.keyMessages')}
            hint={t('ugc.brief.onePerLine')}
            rows={3}
            value={f.key_messages}
            onChange={(e) => set('key_messages', e.target.value)}
          />
          <TextField
            label={t('ugc.brief.platforms')}
            hint={t('ugc.commaHint')}
            value={f.platforms}
            onChange={(e) => set('platforms', e.target.value)}
          />
        </div>
      </Card>

      <Card title={t('ugc.brief.deliverables')}>
        <ul className="flex flex-col gap-3">
          {specs.map((s, i) => (
            <li
              key={i}
              className="grid items-end gap-2 sm:grid-cols-[8rem_6rem_7rem_7rem_minmax(0,1fr)_auto]"
            >
              <NativeSelect
                label={t('ugc.brief.kind')}
                value={s.kind}
                onChange={(e) =>
                  setSpecs(
                    specs.map((x, j) =>
                      j === i ? { ...x, kind: e.target.value as 'video' | 'photo' } : x,
                    ),
                  )
                }
                options={[
                  { value: 'video', label: t('ugc.brief.video') },
                  { value: 'photo', label: t('ugc.brief.photo') },
                ]}
              />
              <TextField
                label={t('ugc.brief.quantity')}
                type="number"
                min={1}
                value={String(s.quantity)}
                onChange={(e) =>
                  setSpecs(
                    specs.map((x, j) => (j === i ? { ...x, quantity: Number(e.target.value) } : x)),
                  )
                }
              />
              <TextField
                label={t('ugc.brief.seconds')}
                type="number"
                min={1}
                value={s.duration_seconds ? String(s.duration_seconds) : ''}
                onChange={(e) =>
                  setSpecs(
                    specs.map((x, j) =>
                      j === i
                        ? { ...x, duration_seconds: e.target.value ? Number(e.target.value) : null }
                        : x,
                    ),
                  )
                }
              />
              <TextField
                label={t('ugc.brief.aspect')}
                value={s.aspect_ratio ?? ''}
                onChange={(e) =>
                  setSpecs(
                    specs.map((x, j) =>
                      j === i ? { ...x, aspect_ratio: e.target.value || null } : x,
                    ),
                  )
                }
              />
              <TextField
                label={t('ugc.brief.notes')}
                value={s.notes ?? ''}
                onChange={(e) =>
                  setSpecs(
                    specs.map((x, j) => (j === i ? { ...x, notes: e.target.value || null } : x)),
                  )
                }
              />
              <IconButton
                label={t('ugc.brief.removeDeliverable', { number: i + 1 })}
                icon={<X aria-hidden className="size-4" />}
                onClick={() => setSpecs(specs.filter((_, j) => j !== i))}
              />
            </li>
          ))}
        </ul>
        <div className="mt-3">
          <Button
            size="sm"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => setSpecs([...specs, { kind: 'photo', quantity: 1 }])}
          >
            {t('ugc.brief.addDeliverable')}
          </Button>
        </div>
      </Card>

      <Card title={t('ugc.brief.budgetAndDates')}>
        <div className="grid gap-3 sm:grid-cols-3">
          <TextField
            label={t('ugc.brief.budget')}
            type="number"
            min={0}
            step="0.01"
            value={f.budget}
            onChange={(e) => set('budget', e.target.value)}
          />
          <TextField
            label={t('ugc.brief.currency')}
            maxLength={3}
            value={f.currency}
            onChange={(e) => set('currency', e.target.value.toUpperCase())}
          />
          <TextField
            label={t('ugc.brief.deadline')}
            type="date"
            value={f.deadline}
            onChange={(e) => set('deadline', e.target.value)}
          />
        </div>
      </Card>

      <Card title={t('ugc.brief.rights')}>
        <p className="mb-3 text-sm text-fg-muted">{t('ugc.brief.rightsNote')}</p>
        <fieldset className="mb-3 flex flex-wrap gap-x-4 gap-y-2">
          <legend className="mb-1 text-sm font-medium">{t('ugc.brief.channels')}</legend>
          {catalog.data?.channels.map((c) => (
            <label key={c.key} className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="size-4 accent-(--accent)"
                checked={f.channels.includes(c.key)}
                onChange={() =>
                  set(
                    'channels',
                    f.channels.includes(c.key)
                      ? f.channels.filter((x) => x !== c.key)
                      : [...f.channels, c.key],
                  )
                }
              />
              {c.label}
            </label>
          ))}
        </fieldset>
        <div className="grid gap-3 sm:grid-cols-3">
          <TextField
            label={t('ugc.brief.territories')}
            hint={t('ugc.territoryHint')}
            value={f.territories}
            onChange={(e) => set('territories', e.target.value)}
          />
          <TextField
            label={t('ugc.brief.termDays')}
            type="number"
            min={1}
            value={f.term_days}
            onChange={(e) => set('term_days', e.target.value)}
          />
          <TextField
            label={t('ugc.brief.exclusivityDays')}
            type="number"
            min={0}
            value={f.exclusivity_days}
            onChange={(e) => set('exclusivity_days', e.target.value)}
          />
        </div>
        <div className="mt-3 flex flex-wrap gap-x-6 gap-y-2">
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              checked={f.paid_usage}
              onChange={() => set('paid_usage', !f.paid_usage)}
            />
            {t('ugc.brief.paidUsage')}
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              checked={f.edits_allowed}
              onChange={() => set('edits_allowed', !f.edits_allowed)}
            />
            {t('ugc.brief.editsAllowed')}
          </label>
        </div>
      </Card>

      <Card title={t('ugc.brief.creatorBrief')}>
        <p className="mb-3 text-sm text-fg-muted">{t('ugc.brief.creatorBriefNote')}</p>
        <TextArea
          label={t('ugc.brief.creatorBriefLabel')}
          rows={8}
          value={f.creator_brief}
          onChange={(e) => set('creator_brief', e.target.value)}
        />
        <AiBriefDraft
          brandId={brandId}
          prompt={[
            f.objective,
            f.audience,
            f.product,
            ...lines(f.key_messages),
            specs
              .map(
                (s) =>
                  `${s.quantity} × ${s.kind}${s.duration_seconds ? ` ${s.duration_seconds}s` : ''}`,
              )
              .join(', '),
          ]
            .filter(Boolean)
            .join('\n')}
          onUse={(text) => set('creator_brief', text)}
        />
      </Card>

      {Object.keys(errors).length === 0 &&
        !(action.error instanceof ApiError && action.error.code === 'ugc.brief_incomplete') && (
          <FormAlert error={action.error} />
        )}
      {action.isSuccess && campaign && <Notice tone="success">{t('ugc.saved')}</Notice>}
      <div className="flex justify-end">
        <Button
          type="submit"
          variant="primary"
          loading={action.isPending}
          unavailableReason={
            f.name.trim() === '' || !brandId ? t('ugc.brief.nameAndBrand') : undefined
          }
        >
          {campaign ? t('ugc.save') : t('ugc.brief.create')}
        </Button>
      </div>
    </form>
  )
}

/** Drafts hooks, a script and a shot list with AI, grounded in the approved brand profile. */
function AiBriefDraft({
  brandId,
  prompt,
  onUse,
}: {
  brandId: string
  prompt: string
  onUse: (text: string) => void
}) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const providers = useAiProviders(active.id, can('content.create'))
  const generations = useAiGenerations(active.id)
  const queryClient = useQueryClient()
  // A new job must show up in the list so its polling starts.
  const track = (id: string) => {
    setJobId(id)
    void queryClient.invalidateQueries({ queryKey: aiKeys.generations(active.id) })
  }
  const [jobId, setJobId] = useState<string | null>(null)
  const action = useUgcAction(active.id)
  const job = generations.data?.find((g) => g.id === jobId)
  const provider = providers.data?.find((p) => p.managed.available) ?? providers.data?.[0]
  if (!can('content.create')) return null

  return (
    <div className="mt-3 flex flex-col gap-3">
      <div>
        <Button
          size="sm"
          icon={<Sparkles aria-hidden className="size-4" />}
          loading={action.isPending || job?.status === 'queued' || job?.status === 'running'}
          unavailableReason={
            prompt.trim().length < 3
              ? t('ugc.brief.fillFirst')
              : !provider
                ? t('ugc.brief.noAi')
                : undefined
          }
          onClick={() =>
            action.mutate(
              async () =>
                unwrap(
                  await api.POST('/workspaces/{workspaceId}/ai/generations', {
                    params: {
                      path: { workspaceId: active.id },
                      header: { 'Idempotency-Key': crypto.randomUUID() },
                    },
                    body: {
                      task_type: 'ugc_script',
                      brand_id: brandId,
                      instructions: prompt.slice(0, 2000),
                      variants: 1,
                      provider: provider?.key ?? '',
                      billing_mode: 'auto',
                    },
                  }),
                ).data,
              { onSuccess: (g) => track((g as { id: string }).id) },
            )
          }
        >
          {t('ugc.brief.draftWithAi')}
        </Button>
      </div>
      <FormAlert error={action.error} />
      {job?.status === 'failed' && (
        <FormAlert message={job.error?.message ?? t('states.errorTitle')} />
      )}
      {job?.outputs.map((o) => (
        <div key={o.id} className="flex flex-col gap-2 rounded-control border border-border p-3">
          <p className="text-xs font-medium text-fg-muted">{t('ugc.brief.aiDraft')}</p>
          <p className="text-sm whitespace-pre-wrap">{o.text}</p>
          {o.issues.map((i) => (
            <p key={i.code} className="text-xs text-warning">
              {i.message}
            </p>
          ))}
          <div>
            <Button size="sm" onClick={() => onUse(o.text)}>
              {t('ugc.brief.useDraft')}
            </Button>
          </div>
        </div>
      ))}
    </div>
  )
}
