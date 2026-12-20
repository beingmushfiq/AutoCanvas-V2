import { Clapperboard, UserPlus } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { RightsExpiryCard } from './RightsExpiryCard.tsx'
import {
  campaignTone,
  money,
  useCampaigns,
  useCreators,
  useMyCampaigns,
  useUgcAction,
  type Creator,
} from './ugcApi.ts'

/** UGC Studio (UGC_CREATION.md §7): the brand's campaigns and creators, or a creator's own campaigns. */
export function UgcStudioPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.ugcStudio.label'))
  const { active, can } = useWorkspace()

  if (!active.features.includes('ugc')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState icon={Clapperboard} title={t('ugc.offTitle')} body={t('ugc.offBody')} />
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      {can('ugc.manage') ? (
        <>
          <PageHeader title={t('nav.modules.ugcStudio.label')} description={t('ugc.description')} />
          <div className="mb-5">
            <RightsExpiryCard />
          </div>
          <ManagerHome />
        </>
      ) : (
        <>
          <PageHeader title={t('ugc.creator.title')} description={t('ugc.creator.description')} />
          <CreatorHome />
        </>
      )}
    </div>
  )
}

function ManagerHome() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === 'creators' ? 'creators' : 'campaigns'
  return (
    <Tabs
      label={t('nav.modules.ugcStudio.label')}
      value={tab}
      onValueChange={(v) => setParams(v === 'campaigns' ? {} : { tab: v }, { replace: true })}
      tabs={[
        {
          value: 'campaigns',
          label: t('ugc.tabs.campaigns'),
          content: tab === 'campaigns' ? <CampaignList /> : null,
        },
        {
          value: 'creators',
          label: t('ugc.tabs.creators'),
          content: tab === 'creators' ? <CreatorDirectory /> : null,
        },
      ]}
    />
  )
}

function CampaignList() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const campaigns = useCampaigns(active.id)
  if (campaigns.isPending) return <LoadingState />
  if (!campaigns.data) return <FormAlert error={campaigns.error} />

  return (
    <div className="flex flex-col gap-4">
      <div>
        <Button asChild variant="primary">
          <Link to="/ugc-studio/campaigns/new">{t('ugc.newCampaign')}</Link>
        </Button>
      </div>
      {campaigns.data.length === 0 && (
        <EmptyState
          icon={Clapperboard}
          title={t('ugc.noCampaignsTitle')}
          body={t('ugc.noCampaignsBody')}
        />
      )}
      <ul className="grid gap-3 md:grid-cols-2">
        {campaigns.data.map((c) => (
          <li key={c.id}>
            <Link
              to={`/ugc-studio/campaigns/${c.id}`}
              className="flex h-full flex-col gap-2 rounded-card border border-border bg-surface p-4 hover:border-accent"
            >
              <div className="flex items-start justify-between gap-2">
                <span className="font-medium">{c.name}</span>
                <StatusBadge tone={campaignTone[c.status]}>
                  {t(`ugc.status.${c.status}`)}
                </StatusBadge>
              </div>
              <span className="text-sm text-fg-muted">
                {c.brand.name}
                {c.deadline &&
                  ` · ${t('ugc.due', { date: new Date(c.deadline).toLocaleDateString(i18n.language, { dateStyle: 'medium' }) })}`}
                {c.budget != null && ` · ${money(c.budget, c.currency, i18n.language)}`}
              </span>
              <span className="text-sm text-fg-muted">
                {t('ugc.counts', {
                  creators: c.counts?.creators ?? 0,
                  review: c.counts?.awaiting_review ?? 0,
                  approved: c.counts?.approved ?? 0,
                })}
              </span>
              {c.status === 'draft' && (c.missing?.length ?? 0) > 0 && (
                <span className="text-xs text-warning">
                  {t('ugc.stillNeeded', { count: c.missing?.length ?? 0 })}
                </span>
              )}
            </Link>
          </li>
        ))}
      </ul>
    </div>
  )
}

function CreatorDirectory() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const creators = useCreators(active.id)
  const [editing, setEditing] = useState<Creator | 'new' | null>(null)
  if (creators.isPending) return <LoadingState />
  if (!creators.data) return <FormAlert error={creators.error} />

  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-fg-muted">{t('ugc.directoryNote')}</p>
      <div>
        <Button
          variant="primary"
          icon={<UserPlus aria-hidden className="size-4" />}
          onClick={() => setEditing('new')}
        >
          {t('ugc.addCreator')}
        </Button>
      </div>
      {creators.data.length === 0 ? (
        <EmptyState
          icon={UserPlus}
          title={t('ugc.noCreatorsTitle')}
          body={t('ugc.noCreatorsBody')}
        />
      ) : (
        <div className="overflow-x-auto rounded-card border border-border bg-surface">
          <table className="w-full text-sm">
            <caption className="sr-only">{t('ugc.tabs.creators')}</caption>
            <thead className="text-xs text-fg-muted">
              <tr className="border-b border-border">
                <th scope="col" className="px-4 py-2 text-start font-medium">
                  {t('ugc.creatorFields.name')}
                </th>
                <th scope="col" className="px-4 py-2 text-start font-medium">
                  {t('ugc.creatorFields.niches')}
                </th>
                <th scope="col" className="px-4 py-2 text-start font-medium">
                  {t('ugc.creatorFields.status')}
                </th>
                <th scope="col" className="px-4 py-2">
                  <span className="sr-only">{t('ugc.edit')}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {creators.data.map((c) => (
                <tr key={c.id} className="border-b border-border last:border-0">
                  <td className="px-4 py-2">
                    <span className="font-medium">{c.name}</span>
                    <span className="block text-xs text-fg-muted">
                      {[c.handle, c.email, c.country].filter(Boolean).join(' · ')}
                    </span>
                  </td>
                  <td className="px-4 py-2 text-fg-muted">{c.niches.join(', ')}</td>
                  <td className="px-4 py-2">
                    {c.status === 'archived'
                      ? t('ugc.archived')
                      : c.joined
                        ? t('ugc.joined')
                        : t('ugc.notJoined')}
                  </td>
                  <td className="px-4 py-2 text-end">
                    <Button size="sm" variant="ghost" onClick={() => setEditing(c)}>
                      {t('ugc.edit')}
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {editing !== null && (
        <CreatorDialog
          creator={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
    </div>
  )
}

function CreatorDialog({ creator, onClose }: { creator: Creator | null; onClose: () => void }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useUgcAction(active.id)
  const [form, setForm] = useState({
    name: creator?.name ?? '',
    email: creator?.email ?? '',
    handle: creator?.handle ?? '',
    country: creator?.country ?? '',
    niches: creator?.niches.join(', ') ?? '',
    portfolio_url: creator?.portfolio_url ?? '',
    rate_note: creator?.rate_note ?? '',
    notes: creator?.notes ?? '',
    status: creator?.status ?? 'active',
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const set = (k: keyof typeof form, v: string) => setForm((f) => ({ ...f, [k]: v }))
  const submit = (e: FormEvent) => {
    e.preventDefault()
    const body = {
      name: form.name,
      email: form.email,
      handle: form.handle || null,
      country: form.country || null,
      niches: form.niches
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean),
      portfolio_url: form.portfolio_url || null,
      rate_note: form.rate_note || null,
      notes: form.notes || null,
      status: form.status as 'active' | 'archived',
    }
    action.mutate(
      async () =>
        creator
          ? unwrap(
              await api.PATCH('/workspaces/{workspaceId}/ugc/creators/{creatorId}', {
                params: { path: { workspaceId: active.id, creatorId: creator.id } },
                body,
              }),
            )
          : unwrap(
              await api.POST('/workspaces/{workspaceId}/ugc/creators', {
                params: { path: { workspaceId: active.id } },
                body,
              }),
            ),
      { onSuccess: onClose },
    )
  }

  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={creator ? t('ugc.editCreator', { name: creator.name }) : t('ugc.addCreator')}
      description={t('ugc.creatorPrivacy')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('ugc.creatorFields.name')}
            value={form.name}
            maxLength={120}
            onChange={(e) => set('name', e.target.value)}
            error={errors.name?.[0]}
          />
          <TextField
            label={t('ugc.creatorFields.email')}
            type="email"
            value={form.email}
            onChange={(e) => set('email', e.target.value)}
            error={errors.email?.[0]}
          />
          <TextField
            label={t('ugc.creatorFields.handle')}
            value={form.handle}
            onChange={(e) => set('handle', e.target.value)}
          />
          <TextField
            label={t('ugc.creatorFields.country')}
            hint={t('ugc.countryHint')}
            maxLength={2}
            value={form.country}
            onChange={(e) => set('country', e.target.value)}
            error={errors.country?.[0]}
          />
        </div>
        <TextField
          label={t('ugc.creatorFields.niches')}
          hint={t('ugc.commaHint')}
          value={form.niches}
          onChange={(e) => set('niches', e.target.value)}
        />
        <TextField
          label={t('ugc.creatorFields.portfolio')}
          type="url"
          value={form.portfolio_url}
          onChange={(e) => set('portfolio_url', e.target.value)}
          error={errors.portfolio_url?.[0]}
        />
        <TextField
          label={t('ugc.creatorFields.rate')}
          value={form.rate_note}
          onChange={(e) => set('rate_note', e.target.value)}
        />
        <TextArea
          label={t('ugc.creatorFields.notes')}
          rows={2}
          value={form.notes}
          onChange={(e) => set('notes', e.target.value)}
        />
        {creator && (
          <NativeSelect
            label={t('ugc.creatorFields.status')}
            value={form.status}
            onChange={(e) => set('status', e.target.value)}
            options={[
              { value: 'active', label: t('ugc.active') },
              { value: 'archived', label: t('ugc.archived') },
            ]}
          />
        )}
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={action.isPending}>
            {t('ugc.save')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function CreatorHome() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const mine = useMyCampaigns(active.id)
  if (mine.isPending) return <LoadingState />
  if (!mine.data) return <FormAlert error={mine.error} />
  if (mine.data.length === 0)
    return (
      <EmptyState
        icon={Clapperboard}
        title={t('ugc.creator.noneTitle')}
        body={t('ugc.creator.noneBody')}
      />
    )

  return (
    <ul className="grid gap-3 md:grid-cols-2">
      {mine.data.map(({ campaign, participation }) => (
        <li key={campaign.id}>
          <Link
            to={`/ugc-studio/campaigns/${campaign.id}`}
            className="flex h-full flex-col gap-2 rounded-card border border-border bg-surface p-4 hover:border-accent"
          >
            <div className="flex items-start justify-between gap-2">
              <span className="font-medium">{campaign.name}</span>
              <StatusBadge tone={participation.status === 'invited' ? 'warning' : 'success'}>
                {t(`ugc.participant.${participation.status}`)}
              </StatusBadge>
            </div>
            <span className="text-sm text-fg-muted">
              {campaign.brand.name}
              {campaign.deadline &&
                ` · ${t('ugc.due', { date: new Date(campaign.deadline).toLocaleDateString(i18n.language, { dateStyle: 'medium' }) })}`}
              {participation.fee != null &&
                ` · ${money(participation.fee, campaign.currency, i18n.language)}`}
            </span>
          </Link>
        </li>
      ))}
    </ul>
  )
}
