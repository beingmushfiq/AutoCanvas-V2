import { Megaphone } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  renderTemplate,
  useWaAction,
  useWaCampaigns,
  useWaTemplates,
  type WaCampaign,
  type WaNumber,
} from './waApi.ts'

const PREVIEW = ['eligible', 'no_consent', 'suppressed', 'recently_messaged', 'invalid'] as const

/** Broadcasts to consented audiences only, with the audience shown before launch. */
export function WaCampaigns({ numbers }: { numbers: WaNumber[] }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const campaigns = useWaCampaigns(active.id)
  const action = useWaAction(active.id)
  const [creating, setCreating] = useState(false)
  const [launching, setLaunching] = useState<WaCampaign | null>(null)
  if (numbers.length === 0) return null
  const n = (v: number) => v.toLocaleString(i18n.language)

  return (
    <div className="flex flex-col gap-4">
      <div>
        <Button variant="primary" onClick={() => setCreating(true)}>
          {t('wa.campaigns.new')}
        </Button>
      </div>
      <p className="text-sm text-fg-muted">{t('wa.campaigns.note')}</p>
      <FormAlert error={action.error} />
      {campaigns.isPending ? (
        <LoadingState />
      ) : (campaigns.data ?? []).length === 0 ? (
        <EmptyState
          icon={Megaphone}
          title={t('wa.campaigns.emptyTitle')}
          body={t('wa.campaigns.emptyBody')}
        />
      ) : (
        <ul className="flex flex-col gap-3">
          {campaigns.data?.map((c) => (
            <li key={c.id}>
              <section
                aria-labelledby={`camp-${c.id}`}
                className="flex flex-col gap-2 rounded-card border border-border bg-surface p-4"
              >
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <h2 id={`camp-${c.id}`} className="font-medium">
                    {c.name}
                  </h2>
                  <StatusBadge
                    tone={
                      c.status === 'sent' ? 'success' : c.status === 'sending' ? 'pending' : 'info'
                    }
                  >
                    {t(`wa.campaignStatus.${c.status}`)}
                  </StatusBadge>
                </div>
                <p className="text-xs text-fg-muted">
                  {c.template.name} · {t(`wa.categories.${c.template.category as 'marketing'}`)}
                  {c.audience_tags.length
                    ? ` · ${t('wa.campaigns.tags', { tags: c.audience_tags.join(', ') })}`
                    : ` · ${t('wa.campaigns.everyone')}`}
                </p>
                {c.summary && (
                  <p className="text-sm">
                    {PREVIEW.map((k) => `${t(`wa.preview.${k}`)} ${n(c.summary?.[k] ?? 0)}`).join(
                      ' · ',
                    )}
                  </p>
                )}
                {Object.keys(c.delivery).length > 0 && (
                  <p className="text-xs text-fg-muted">
                    {Object.entries(c.delivery)
                      .map(([k, v]) => `${t(`wa.status.${k as 'sent'}`)} ${n(v)}`)
                      .join(' · ')}
                  </p>
                )}
                {c.status === 'draft' && (
                  <div>
                    <Button size="sm" variant="primary" onClick={() => setLaunching(c)}>
                      {t('wa.campaigns.review')}
                    </Button>
                  </div>
                )}
              </section>
            </li>
          ))}
        </ul>
      )}
      {creating && (
        <CampaignDialog
          numbers={numbers}
          onClose={() => setCreating(false)}
          onCreated={(c) => {
            setCreating(false)
            setLaunching(c)
          }}
        />
      )}
      {launching && <LaunchDialog campaign={launching} onClose={() => setLaunching(null)} />}
    </div>
  )
}

function CampaignDialog({
  numbers,
  onClose,
  onCreated,
}: {
  numbers: WaNumber[]
  onClose: () => void
  onCreated: (c: WaCampaign) => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const templates = useWaTemplates(active.id)
  const action = useWaAction(active.id)
  const [f, setF] = useState({
    name: '',
    number: numbers[0]?.id ?? '',
    template: '',
    tags: '',
    variables: [] as string[],
  })
  const number = numbers.find((x) => x.id === f.number)
  const options = (templates.data ?? []).filter(
    (x) => x.status === 'approved' && x.account_id === number?.account.id,
  )
  const template = options.find((x) => x.id === f.template)
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/whatsapp/campaigns', {
            params: { path: { workspaceId: active.id } },
            body: {
              name: f.name,
              phone_number_id: f.number,
              template_id: f.template,
              audience_tags: f.tags
                .split(',')
                .map((x) => x.trim())
                .filter(Boolean),
              variables: f.variables,
            },
          }),
        ).data,
      { onSuccess: (c) => onCreated(c as WaCampaign) },
    )
  }
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('wa.campaigns.new')}
      className="w-[min(36rem,calc(100vw-2rem))]"
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <TextField
          label={t('wa.campaigns.name')}
          value={f.name}
          maxLength={120}
          onChange={(e) => setF({ ...f, name: e.target.value })}
          error={errors.name?.[0]}
        />
        <div className="grid gap-3 sm:grid-cols-2">
          <NativeSelect
            label={t('wa.campaigns.number')}
            value={f.number}
            onChange={(e) => setF({ ...f, number: e.target.value, template: '' })}
            options={numbers.map((x) => ({ value: x.id, label: x.display_number }))}
          />
          <NativeSelect
            label={t('wa.campaigns.template')}
            value={f.template}
            onChange={(e) => setF({ ...f, template: e.target.value, variables: [] })}
            options={[
              {
                value: '',
                label: options.length ? t('wa.inbox.chooseTemplate') : t('wa.inbox.noApproved'),
              },
              ...options.map((x) => ({ value: x.id, label: x.name })),
            ]}
          />
        </div>
        <TextField
          label={t('wa.campaigns.audienceTags')}
          hint={t('wa.campaigns.audienceHint')}
          value={f.tags}
          onChange={(e) => setF({ ...f, tags: e.target.value })}
        />
        {template &&
          Array.from({ length: template.variable_count }, (_, i) => (
            <TextField
              key={i}
              label={t('wa.inbox.variable', { number: i + 1 })}
              value={f.variables[i] ?? ''}
              onChange={(e) =>
                setF({ ...f, variables: Object.assign([...f.variables], { [i]: e.target.value }) })
              }
            />
          ))}
        {template && (
          <p className="rounded-control bg-surface-muted p-2 text-sm whitespace-pre-wrap">
            {renderTemplate(template.body, f.variables)}
          </p>
        )}
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={
              !template
                ? t('wa.inbox.chooseTemplate')
                : f.name.trim() === ''
                  ? t('wa.campaigns.nameFirst')
                  : undefined
            }
          >
            {t('wa.campaigns.preview')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function LaunchDialog({ campaign, onClose }: { campaign: WaCampaign; onClose: () => void }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const action = useWaAction(active.id)
  const preview = campaign.preview
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('wa.campaigns.launchTitle', { name: campaign.name })}
      description={t('wa.campaigns.launchNote')}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            variant="primary"
            loading={action.isPending}
            unavailableReason={
              (preview?.eligible ?? 0) === 0 ? t('wa.campaigns.noneEligible') : undefined
            }
            onClick={() =>
              action.mutate(
                async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/whatsapp/campaigns/{campaignId}/launch',
                      { params: { path: { workspaceId: active.id, campaignId: campaign.id } } },
                    ),
                  ),
                { onSuccess: onClose },
              )
            }
          >
            {t('wa.campaigns.send', { count: preview?.eligible ?? 0 })}
          </Button>
        </>
      }
    >
      {preview ? (
        <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
          {PREVIEW.map((k) => (
            <div key={k} className="contents">
              <dt className={k === 'eligible' ? 'font-medium' : 'text-fg-muted'}>
                {t(`wa.preview.${k}`)}
              </dt>
              <dd className="text-end tabular-nums">{preview[k].toLocaleString(i18n.language)}</dd>
            </div>
          ))}
        </dl>
      ) : (
        <LoadingState />
      )}
      <FormAlert error={action.error} />
    </Dialog>
  )
}
