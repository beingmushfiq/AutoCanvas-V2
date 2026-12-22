import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Sparkles } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useBrandAccounts } from '../content/contentApi.ts'
import { useFeed } from '../feed/feedApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  aiKeys,
  useAiCredits,
  useAiGenerations,
  useAiProviders,
  type AiGenerationRequest,
} from './aiApi.ts'
import { AiImagesPanel } from './AiImagesPanel.tsx'
import { GenerationResult } from './GenerationResult.tsx'

type Task = AiGenerationRequest['task_type']
type Mode = AiGenerationRequest['billing_mode']

const STUDIO_TASKS: Task[] = ['copy', 'ideas', 'rewrite', 'research', 'strategy', 'translation']

/** AI Studio (Design.md §4.5): brief on the left, results on the right. */
export function AiStudioPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.aiStudio.label'))
  const queryClient = useQueryClient()
  const { active, can } = useWorkspace()
  const { brands, active: activeBrand } = useActiveBrand()
  const providers = useAiProviders(active.id)
  const generations = useAiGenerations(active.id)
  const credits = useAiCredits(active.id)
  const saved = useFeed(active.id, { mode: 'saved' })

  const [brandChoice, setBrandId] = useState('')
  // Brands load after the page; until someone picks one, follow the active brand.
  const brandId = brandChoice || activeBrand?.id || brands[0]?.id || ''
  const [task, setTask] = useState<Task>('copy')
  const [studioTab, setStudioTab] = useState<'text' | 'images'>('text')
  const [instructions, setInstructions] = useState('')
  const [draft, setDraft] = useState('')
  const [targetLanguage, setTargetLanguage] = useState('Bangla')
  const [variants, setVariants] = useState(3)
  const [provider, setProvider] = useState('')
  const [mode, setMode] = useState<Mode>('auto')
  const [sources, setSources] = useState<string[]>([])
  const [destinations, setDestinations] = useState<string[]>([])
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const accounts = useBrandAccounts(active.id, brandId || null)

  const providerList = providers.data ?? []
  const chosen =
    providerList.find((p) => p.key === provider) ??
    providerList.find((p) => p.managed.available) ??
    providerList[0]
  const savedItems = saved.data?.pages.flatMap((p) => p.data) ?? []
  const list = generations.data ?? []
  const selected = list.find((g) => g.id === selectedId) ?? list[0]
  // When a run finishes, its held credits are released and the actual charge applied: refresh the balance.
  const running = list.filter((g) => g.status === 'queued' || g.status === 'running').length
  useEffect(() => {
    if (running === 0) void queryClient.invalidateQueries({ queryKey: aiKeys.credits(active.id) })
  }, [running, queryClient, active.id])

  const generate = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/ai/generations', {
          params: {
            path: { workspaceId: active.id },
            header: { 'Idempotency-Key': crypto.randomUUID() },
          },
          body: {
            task_type: task,
            brand_id: brandId,
            instructions,
            draft: task === 'rewrite' || task === 'translation' ? draft : null,
            target_language: task === 'translation' ? targetLanguage.trim() || null : null,
            variants,
            provider: chosen?.key ?? '',
            billing_mode: mode,
            source_feed_item_ids: sources,
            destination_account_ids: destinations,
          },
        }),
      ).data,
    onSuccess: async (job) => {
      setSelectedId(job.id)
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: aiKeys.generations(active.id) }),
        queryClient.invalidateQueries({ queryKey: aiKeys.credits(active.id) }),
      ])
    },
  })

  const routeNote = (() => {
    if (!chosen) return null
    const ownKey = chosen.byok.key && chosen.byok.key.status !== 'invalid'
    if (mode === 'byok' || (mode === 'auto' && ownKey))
      return ownKey ? t('ai.route.byok') : t('ai.route.noKey')
    return chosen.managed.available
      ? t('ai.route.managed', { count: chosen.max_credits_per_run ?? 0 })
      : chosen.managed.reason
  })()
  const reason = !brandId
    ? t('content.chooseBrand')
    : instructions.trim().length < 3
      ? t('ai.needInstructions')
      : (task === 'rewrite' || task === 'translation') && draft.trim() === ''
        ? t('ai.needDraft')
        : task === 'translation' && targetLanguage.trim() === ''
          ? t('ai.needTargetLanguage')
          : !can('content.create')
            ? t('ai.noPermission')
            : undefined

  const toggle = (ids: string[], id: string, max: number) =>
    ids.includes(id) ? ids.filter((x) => x !== id) : ids.length < max ? [...ids, id] : ids
  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (!reason) generate.mutate()
  }

  return (
    <div className="mx-auto w-full max-w-7xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        eyebrow={t('nav.groups.create')}
        title={t('nav.modules.aiStudio.label')}
        description={t('ai.description')}
        actions={
          credits.data ? (
            <Link
              to="/settings?tab=ai"
              className="inline-flex items-center gap-2 rounded-full border border-border bg-surface px-3 py-1.5 font-mono text-xs text-fg-muted shadow-card transition-colors hover:border-accent/40 hover:text-fg tabular"
            >
              <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
              {t('ai.balance', {
                count: credits.data.balance,
                allowance: credits.data.monthly_allowance,
              })}
            </Link>
          ) : undefined
        }
      />
      <Tabs
        label={t('nav.modules.aiStudio.label')}
        value={studioTab}
        onValueChange={(v) => setStudioTab(v as 'text' | 'images')}
        tabs={[
          {
            value: 'text',
            label: t('ai.tabs.text'),
            content: (
              <div className="grid gap-6 lg:grid-cols-[24rem_minmax(0,1fr)]">
                <Card title={t('ai.brief')}>
                  <form onSubmit={submit} className="flex flex-col gap-4">
                    <NativeSelect
                      label={t('content.brand')}
                      value={brandId}
                      onChange={(e) => {
                        setBrandId(e.target.value)
                        setDestinations([])
                      }}
                      options={[
                        { value: '', label: t('content.chooseBrand') },
                        ...brands.map((b) => ({ value: b.id, label: b.name })),
                      ]}
                    />
                    <NativeSelect
                      label={t('ai.taskLabel')}
                      value={task}
                      onChange={(e) => setTask(e.target.value as Task)}
                      options={STUDIO_TASKS.map((k) => ({
                        value: k,
                        label: t(`ai.task.${k}`),
                      }))}
                    />
                    <TextArea
                      label={t('ai.instructions')}
                      hint={t('ai.instructionsHint')}
                      rows={4}
                      value={instructions}
                      onChange={(e) => setInstructions(e.target.value)}
                      maxLength={4000}
                    />
                    {(task === 'rewrite' || task === 'translation') && (
                      <TextArea
                        label={task === 'translation' ? t('ai.sourceText') : t('ai.draft')}
                        rows={4}
                        value={draft}
                        onChange={(e) => setDraft(e.target.value)}
                        maxLength={5000}
                      />
                    )}
                    {task === 'translation' && (
                      <TextField
                        label={t('ai.targetLanguage')}
                        hint={t('ai.targetLanguageHint')}
                        value={targetLanguage}
                        onChange={(e) => setTargetLanguage(e.target.value)}
                        maxLength={60}
                      />
                    )}
                    <NativeSelect
                      label={t('ai.variants')}
                      value={String(variants)}
                      onChange={(e) => setVariants(Number(e.target.value))}
                      options={[1, 2, 3, 4, 5].map((n) => ({ value: String(n), label: String(n) }))}
                    />

                    <fieldset className="flex flex-col gap-2">
                      <legend className="mb-1 text-sm font-medium">{t('ai.sources')}</legend>
                      {savedItems.length === 0 ? (
                        <p className="text-xs text-fg-muted">{t('ai.noSaved')}</p>
                      ) : (
                        savedItems.slice(0, 12).map((item) => (
                          <label key={item.id} className="flex items-start gap-2 text-sm">
                            <input
                              type="checkbox"
                              className="mt-0.5 size-4 accent-accent"
                              checked={sources.includes(item.id)}
                              onChange={() => setSources((s) => toggle(s, item.id, 5))}
                            />
                            <span className="line-clamp-2">{item.title ?? item.text_excerpt}</span>
                          </label>
                        ))
                      )}
                    </fieldset>

                    {(accounts.data?.length ?? 0) > 0 && (
                      <fieldset className="flex flex-col gap-2">
                        <legend className="mb-1 text-sm font-medium">{t('ai.fitFor')}</legend>
                        {accounts.data?.map((a) => (
                          <label key={a.id} className="flex items-center gap-2 text-sm">
                            <input
                              type="checkbox"
                              className="size-4 accent-accent"
                              checked={destinations.includes(a.id)}
                              onChange={() => setDestinations((d) => toggle(d, a.id, 10))}
                            />
                            {a.display_name}
                          </label>
                        ))}
                      </fieldset>
                    )}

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
                    {routeNote && <p className="text-xs text-fg-muted">{routeNote}</p>}
                    {chosen?.price && (
                      <p className="text-xs text-fg-muted">
                        {t('ai.price', {
                          input: chosen.price.input_usd_per_mtok,
                          output: chosen.price.output_usd_per_mtok,
                          date: chosen.price.verified_at,
                        })}
                      </p>
                    )}
                    <FormAlert error={generate.error} />
                    <Button
                      type="submit"
                      variant="primary"
                      icon={<Sparkles aria-hidden className="size-4" />}
                      loading={generate.isPending}
                      unavailableReason={reason}
                    >
                      {t('ai.generate')}
                    </Button>
                  </form>
                </Card>

                <div className="flex min-w-0 flex-col gap-5">
                  {selected ? (
                    <GenerationResult generation={selected} />
                  ) : (
                    <EmptyState
                      icon={Sparkles}
                      title={t('ai.emptyTitle')}
                      body={t('ai.emptyBody')}
                    />
                  )}
                  {list.length > 1 && (
                    <Card title={t('ai.history')}>
                      <ul className="flex flex-col divide-y divide-border">
                        {list.map((g) => (
                          <li key={g.id}>
                            <button
                              type="button"
                              onClick={() => setSelectedId(g.id)}
                              aria-current={g.id === selected?.id ? 'true' : undefined}
                              className={cn(
                                'flex w-full items-center justify-between gap-3 py-2 text-start text-sm hover:text-accent',
                                g.id === selected?.id && 'font-medium',
                              )}
                            >
                              <span className="truncate">
                                {t(`ai.task.${g.task_type}`)} · {g.instructions}
                              </span>
                              <StatusBadge
                                tone={
                                  g.status === 'completed'
                                    ? 'success'
                                    : g.status === 'failed'
                                      ? 'danger'
                                      : 'pending'
                                }
                              >
                                {t(`ai.status.${g.status}`)}
                              </StatusBadge>
                            </button>
                          </li>
                        ))}
                      </ul>
                    </Card>
                  )}
                </div>
              </div>
            ),
          },
          {
            value: 'images',
            label: t('ai.tabs.images'),
            content: <AiImagesPanel />,
          },
        ]}
      />
    </div>
  )
}
