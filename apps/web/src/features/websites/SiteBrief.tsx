import { Sparkles, Trash2 } from 'lucide-react'
import { useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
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
import { useBrands } from '../brands/brandsApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useSiteAction, type Brief, type SiteDetail } from './webApi.ts'

const TEXT_FIELDS = [
  'business',
  'audience',
  'goals',
  'offer',
  'tone',
  'call_to_action',
  'notes',
] as const

/** The brief the site is planned from, the AI planner, and agency delivery (milestones, maintenance). */
export function SiteBrief({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const brands = useBrands(active.id)
  const action = useSiteAction(active.id)
  const [brief, setBrief] = useState<Brief>(site.brief)
  const [pages, setPages] = useState((site.brief.pages ?? []).join(', '))
  const [meta, setMeta] = useState({
    brand_id: site.brand_id ?? '',
    client_name: site.client_name ?? '',
    maintenance_plan: site.maintenance_plan,
    next_review_on: site.next_review_on ?? '',
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const edit = can('website.edit')
  const body = {
    ...brief,
    pages: pages
      .split(',')
      .map((p) => p.trim())
      .filter(Boolean),
  }

  const save = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(async () =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/websites/{projectId}', {
          params: { path: { workspaceId: active.id, projectId: site.id } },
          body: {
            brief: body,
            brand_id: meta.brand_id || null,
            client_name: meta.client_name || null,
            maintenance_plan: meta.maintenance_plan,
            next_review_on: meta.next_review_on || null,
          },
        }),
      ),
    )
  }

  return (
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
      <form noValidate onSubmit={save} className="flex flex-col gap-4">
        <fieldset disabled={!edit} className="flex flex-col gap-3">
          <legend className="mb-1 text-sm font-semibold">{t('site.brief.title')}</legend>
          {TEXT_FIELDS.map((k) => (
            <TextArea
              key={k}
              label={t(`site.brief.${k}`)}
              rows={k === 'notes' ? 3 : 2}
              value={brief[k] ?? ''}
              onChange={(e) => setBrief({ ...brief, [k]: e.target.value })}
              error={errors[`brief.${k}`]?.[0]}
            />
          ))}
          <TextField
            label={t('site.brief.pages')}
            hint={t('site.brief.pagesHint')}
            value={pages}
            onChange={(e) => setPages(e.target.value)}
            error={errors['brief.pages']?.[0]}
          />
        </fieldset>
        <fieldset disabled={!edit} className="grid gap-3 sm:grid-cols-2">
          <legend className="mb-1 text-sm font-semibold">{t('site.brief.delivery')}</legend>
          <NativeSelect
            label={t('site.brand')}
            value={meta.brand_id}
            onChange={(e) => setMeta({ ...meta, brand_id: e.target.value })}
            options={[
              { value: '', label: t('site.noBrand') },
              ...(brands.data ?? []).map((b) => ({ value: b.id, label: b.name })),
            ]}
            error={errors.brand_id?.[0]}
          />
          <TextField
            label={t('site.client')}
            value={meta.client_name}
            onChange={(e) => setMeta({ ...meta, client_name: e.target.value })}
          />
          <NativeSelect
            label={t('site.brief.maintenance')}
            value={meta.maintenance_plan}
            onChange={(e) => setMeta({ ...meta, maintenance_plan: e.target.value as 'none' })}
            options={(['none', 'monthly', 'quarterly'] as const).map((k) => ({
              value: k,
              label: t(`site.brief.plans.${k}`),
            }))}
          />
          <TextField
            label={t('site.brief.nextReview')}
            type="date"
            value={meta.next_review_on}
            onChange={(e) => setMeta({ ...meta, next_review_on: e.target.value })}
          />
        </fieldset>
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        {action.isSuccess && <Notice tone="success">{t('site.saved')}</Notice>}
        {edit && (
          <div>
            <Button type="submit" variant="primary" loading={action.isPending}>
              {t('site.brief.save')}
            </Button>
          </div>
        )}
      </form>
      <div className="flex flex-col gap-5">
        {edit && <Planner site={site} brandId={meta.brand_id} brief={body} />}
        <Milestones site={site} />
      </div>
    </div>
  )
}

/** Drafts pages from the brief with AI; every page lands as a draft that needs checking and review. */
function Planner({ site, brandId, brief }: { site: SiteDetail; brandId: string; brief: Brief }) {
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
  const action = useSiteAction(active.id)
  const [jobId, setJobId] = useState<string | null>(null)
  const [result, setResult] = useState<{ created: string[]; skipped: string[] } | null>(null)
  const job = generations.data?.find((g) => g.id === jobId)
  const provider = providers.data?.find((p) => p.managed.available) ?? providers.data?.[0]
  const output = job?.outputs[0]
  const prompt = [
    `Site: ${site.name} (${site.site_type})`,
    ...Object.entries(brief)
      .filter(([k, v]) => k !== 'pages' && typeof v === 'string' && v.trim() !== '')
      .map(([k, v]) => `${k.replace(/_/g, ' ')}: ${String(v)}`),
    brief.pages?.length ? `Pages wanted: ${brief.pages.join(', ')}` : '',
  ]
    .filter(Boolean)
    .join('\n')

  return (
    <Card title={t('site.plan.title')}>
      <div className="flex flex-col gap-3">
        <p className="text-sm text-fg-muted">{t('site.plan.note')}</p>
        {!can('content.create') ? (
          <p className="text-sm text-fg-muted">{t('site.plan.noAccess')}</p>
        ) : (
          <div>
            <Button
              size="sm"
              icon={<Sparkles aria-hidden className="size-4" />}
              loading={action.isPending || job?.status === 'queued' || job?.status === 'running'}
              unavailableReason={
                !brandId
                  ? t('site.plan.brandFirst')
                  : prompt.split('\n').length < 3
                    ? t('site.plan.briefFirst')
                    : !provider
                      ? t('site.plan.noAi')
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
                          task_type: 'site_plan',
                          brand_id: brandId,
                          instructions: prompt.slice(0, 2000),
                          variants: 1,
                          provider: provider?.key ?? '',
                          billing_mode: 'auto',
                        },
                      }),
                    ).data,
                  {
                    onSuccess: (g) => {
                      setResult(null)
                      track((g as { id: string }).id)
                    },
                  },
                )
              }
            >
              {t('site.plan.generate')}
            </Button>
          </div>
        )}
        {job?.status === 'failed' && (
          <FormAlert message={job.error?.message ?? t('states.errorTitle')} />
        )}
        {output && !result && (
          <div className="flex flex-col gap-2">
            <p className="text-sm">{t('site.plan.ready')}</p>
            <Button
              size="sm"
              variant="primary"
              loading={action.isPending}
              onClick={() =>
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/websites/{projectId}/plan', {
                        params: { path: { workspaceId: active.id, projectId: site.id } },
                        body: { output_id: output.id },
                      }),
                    ).data,
                  { onSuccess: (r) => setResult(r as { created: string[]; skipped: string[] }) },
                )
              }
            >
              {t('site.plan.apply')}
            </Button>
          </div>
        )}
        {result && (
          <Notice tone="success">
            {t('site.plan.applied', { count: result.created.length })}
            {result.skipped.length > 0
              ? ` ${t('site.plan.skipped', { paths: result.skipped.join(', ') })}`
              : ''}
          </Notice>
        )}
        <FormAlert error={action.error} />
      </div>
    </Card>
  )
}

function Milestones({ site }: { site: SiteDetail }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useSiteAction(active.id)
  const [f, setF] = useState({ title: '', due_on: '' })
  const base = { workspaceId: active.id, projectId: site.id }
  return (
    <Card title={t('site.milestones.title')}>
      <div className="flex flex-col gap-3">
        {site.milestones.length === 0 ? (
          <p className="text-sm text-fg-muted">{t('site.milestones.none')}</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {site.milestones.map((m) => (
              <li key={m.id} className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  aria-label={t('site.milestones.done', { title: m.title })}
                  checked={m.status === 'done'}
                  disabled={!can('website.edit')}
                  onChange={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.PATCH(
                          '/workspaces/{workspaceId}/websites/{projectId}/milestones/{milestoneId}',
                          {
                            params: { path: { ...base, milestoneId: m.id } },
                            body: { status: m.status === 'done' ? 'open' : 'done' },
                          },
                        ),
                      ),
                    )
                  }
                />
                <span
                  className={m.status === 'done' ? 'flex-1 text-fg-muted line-through' : 'flex-1'}
                >
                  {m.title}
                  {m.due_on
                    ? ` · ${new Date(`${m.due_on}T00:00:00`).toLocaleDateString(i18n.language, { dateStyle: 'medium' })}`
                    : ''}
                </span>
                {can('website.edit') && (
                  <IconButton
                    size="sm"
                    label={t('site.milestones.remove', { title: m.title })}
                    icon={<Trash2 aria-hidden className="size-4" />}
                    onClick={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.DELETE(
                            '/workspaces/{workspaceId}/websites/{projectId}/milestones/{milestoneId}',
                            { params: { path: { ...base, milestoneId: m.id } } },
                          ),
                        ),
                      )
                    }
                  />
                )}
              </li>
            ))}
          </ul>
        )}
        {can('website.edit') && (
          <form
            noValidate
            className="flex flex-col gap-2"
            onSubmit={(e) => {
              e.preventDefault()
              action.mutate(
                async () =>
                  unwrap(
                    await api.POST('/workspaces/{workspaceId}/websites/{projectId}/milestones', {
                      params: { path: base },
                      body: { title: f.title, due_on: f.due_on || null },
                    }),
                  ),
                { onSuccess: () => setF({ title: '', due_on: '' }) },
              )
            }}
          >
            <TextField
              label={t('site.milestones.new')}
              value={f.title}
              maxLength={160}
              onChange={(e) => setF({ ...f, title: e.target.value })}
            />
            <TextField
              label={t('site.milestones.due')}
              type="date"
              value={f.due_on}
              onChange={(e) => setF({ ...f, due_on: e.target.value })}
            />
            <div>
              <Button
                type="submit"
                size="sm"
                loading={action.isPending}
                unavailableReason={
                  f.title.trim() === '' ? t('site.milestones.titleFirst') : undefined
                }
              >
                {t('site.milestones.add')}
              </Button>
            </div>
          </form>
        )}
      </div>
    </Card>
  )
}
