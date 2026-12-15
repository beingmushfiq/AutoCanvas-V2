import { ChevronLeft, Image as ImageIcon, Video } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { CampaignBriefForm } from './CampaignBriefForm.tsx'
import { CreatorCampaignView } from './CreatorCampaignView.tsx'
import { ParticipantPanel } from './ParticipantPanel.tsx'
import { FileThumb } from './FileThumb.tsx'
import {
  campaignTone,
  deliverableTone,
  useCampaign,
  useCreators,
  useDeliverables,
  useUgcAction,
} from './ugcApi.ts'

/** One campaign: the brand team's workspace, or the creator's view of it. */
export function CampaignPage() {
  const { campaignId = 'new' } = useParams()
  const { can } = useWorkspace()
  if (campaignId === 'new') return <NewCampaign />
  return can('ugc.manage') ? (
    <ManagerCampaign id={campaignId} />
  ) : (
    <CreatorCampaignView id={campaignId} />
  )
}

function Back() {
  const { t } = useTranslation()
  return (
    <Link
      to="/ugc-studio"
      className="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
    >
      <ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />
      {t('nav.modules.ugcStudio.label')}
    </Link>
  )
}

function NewCampaign() {
  const { t } = useTranslation()
  useDocumentTitle(t('ugc.newCampaign'))
  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-5 px-4 py-6 md:px-8 md:py-8">
      <Back />
      <h1 className="text-2xl font-semibold tracking-tight">{t('ugc.newCampaign')}</h1>
      <CampaignBriefForm campaign={null} />
    </div>
  )
}

function ManagerCampaign({ id }: { id: string }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const campaign = useCampaign(active.id, id)
  const action = useUgcAction(active.id)
  const [params, setParams] = useSearchParams()
  const [confirmClose, setConfirmClose] = useState(false)
  useDocumentTitle(campaign.data?.name ?? t('nav.modules.ugcStudio.label'))
  const tab = ['brief', 'creators', 'submissions'].includes(params.get('tab') ?? '')
    ? (params.get('tab') as string)
    : 'brief'
  if (campaign.isPending) return <LoadingState />
  if (!campaign.data)
    return (
      <div className="p-8">
        <FormAlert error={campaign.error} />
      </div>
    )
  const c = campaign.data
  const path = { params: { path: { workspaceId: active.id, campaignId: c.id } } }

  return (
    <div className="mx-auto flex w-full max-w-5xl flex-col gap-4 px-4 py-6 md:px-8 md:py-8">
      <Back />
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">{c.name}</h1>
          <p className="text-sm text-fg-muted">
            {c.brand.name}
            {c.deadline &&
              ` · ${t('ugc.due', { date: new Date(c.deadline).toLocaleDateString(i18n.language, { dateStyle: 'medium' }) })}`}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <StatusBadge tone={campaignTone[c.status]}>{t(`ugc.status.${c.status}`)}</StatusBadge>
          {c.status === 'draft' && (
            <Button
              variant="primary"
              loading={action.isPending}
              unavailableReason={
                (c.missing?.length ?? 0) > 0 ? t('ugc.completeBriefFirst') : undefined
              }
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/open',
                      path,
                    ),
                  ),
                )
              }
            >
              {t('ugc.openCampaign')}
            </Button>
          )}
          {c.status === 'open' && (
            <Button variant="ghost" onClick={() => setConfirmClose(true)}>
              {t('ugc.closeCampaign')}
            </Button>
          )}
        </div>
      </div>
      <FormAlert error={action.error} />
      <Tabs
        label={c.name}
        value={tab}
        onValueChange={(v) => setParams(v === 'brief' ? {} : { tab: v }, { replace: true })}
        tabs={[
          {
            value: 'brief',
            label: t('ugc.tabs.brief'),
            content: tab === 'brief' ? <CampaignBriefForm key={c.id} campaign={c} /> : null,
          },
          {
            value: 'creators',
            label: t('ugc.tabs.campaignCreators'),
            content: tab === 'creators' ? <Creators campaignId={c.id} /> : null,
          },
          {
            value: 'submissions',
            label: `${t('ugc.tabs.submissions')}${c.counts?.awaiting_review ? ` (${c.counts.awaiting_review})` : ''}`,
            content: tab === 'submissions' ? <Submissions campaignId={c.id} /> : null,
          },
        ]}
      />
      <Dialog
        open={confirmClose}
        onOpenChange={setConfirmClose}
        title={t('ugc.closeTitle')}
        description={t('ugc.closeBody')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmClose(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="danger"
              onClick={() =>
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST(
                        '/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/close',
                        path,
                      ),
                    ),
                  { onSuccess: () => setConfirmClose(false) },
                )
              }
            >
              {t('ugc.closeCampaign')}
            </Button>
          </>
        }
      />
    </div>
  )
}

function Creators({ campaignId }: { campaignId: string }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const campaign = useCampaign(active.id, campaignId)
  const creators = useCreators(active.id)
  const action = useUgcAction(active.id)
  const [creatorId, setCreatorId] = useState('')
  const [fee, setFee] = useState('')
  const c = campaign.data
  if (!c) return <LoadingState />
  const taken = new Set(
    c.participants.filter((p) => p.status !== 'declined').map((p) => p.creator.id),
  )
  const available = (creators.data ?? []).filter((x) => x.status === 'active' && !taken.has(x.id))

  return (
    <div className="flex flex-col gap-4">
      {c.status === 'open' ? (
        <form
          className="flex flex-wrap items-end gap-3 rounded-card border border-border bg-surface p-4"
          onSubmit={(e) => {
            e.preventDefault()
            action.mutate(
              async () =>
                unwrap(
                  await api.POST(
                    '/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/participants',
                    {
                      params: { path: { workspaceId: active.id, campaignId } },
                      body: {
                        creator_id: creatorId,
                        fee: fee === '' ? null : Math.round(Number(fee) * 100),
                      },
                    },
                  ),
                ),
              {
                onSuccess: () => {
                  setCreatorId('')
                  setFee('')
                },
              },
            )
          }}
        >
          <div className="min-w-56 flex-1">
            <NativeSelect
              label={t('ugc.inviteCreator')}
              value={creatorId}
              onChange={(e) => setCreatorId(e.target.value)}
              options={[
                {
                  value: '',
                  label: available.length ? t('ugc.chooseCreator') : t('ugc.noneToInvite'),
                },
                ...available.map((x) => ({ value: x.id, label: x.name })),
              ]}
            />
          </div>
          <div className="w-36">
            <TextField
              label={t('ugc.fee', { currency: c.currency })}
              type="number"
              min={0}
              step="0.01"
              value={fee}
              onChange={(e) => setFee(e.target.value)}
            />
          </div>
          <Button
            type="submit"
            variant="primary"
            className="mb-0"
            loading={action.isPending}
            unavailableReason={creatorId === '' ? t('ugc.chooseCreator') : undefined}
          >
            {t('ugc.invite')}
          </Button>
          <p className="basis-full text-xs text-fg-muted">{t('ugc.inviteNote')}</p>
        </form>
      ) : (
        <p className="text-sm text-fg-muted">
          {c.status === 'draft' ? t('ugc.openToInvite') : t('ugc.closedNote')}
        </p>
      )}
      <FormAlert error={action.error} />
      {c.participants.length === 0 ? (
        <EmptyState
          icon={ImageIcon}
          title={t('ugc.noParticipantsTitle')}
          body={t('ugc.noParticipantsBody')}
        />
      ) : (
        <ul className="flex flex-col gap-3">
          {c.participants.map((p) => (
            <li key={p.id}>
              <ParticipantPanel campaign={c} participant={p} />
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

export function Submissions({ campaignId }: { campaignId: string }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const list = useDeliverables(active.id, campaignId)
  if (list.isPending) return <LoadingState />
  if (!list.data) return <FormAlert error={list.error} />
  if (list.data.length === 0)
    return (
      <EmptyState
        icon={Video}
        title={t('ugc.noSubmissionsTitle')}
        body={t('ugc.noSubmissionsBody')}
      />
    )

  return (
    <ul className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
      {list.data.map((d) => (
        <li key={d.id}>
          <Link
            to={`/ugc-studio/deliverables/${d.id}`}
            className="flex items-center gap-3 px-4 py-3 hover:bg-surface-muted"
          >
            <FileThumb file={d.current_revision?.file ?? null} />
            <span className="min-w-0 flex-1">
              <span className="block truncate font-medium">{d.title}</span>
              <span className="block text-xs text-fg-muted">
                {d.creator.name} · {t('ugc.version', { number: d.current_revision?.number ?? 1 })} ·{' '}
                {t(`ugc.classes.${d.content_class}`)}
                {d.disclosure && ` · ${d.disclosure}`} ·{' '}
                {new Date(d.updated_at).toLocaleDateString(i18n.language, { dateStyle: 'medium' })}
              </span>
            </span>
            <StatusBadge tone={deliverableTone[d.status]}>
              {t(`ugc.deliverableStatus.${d.status}`)}
            </StatusBadge>
          </Link>
        </li>
      ))}
    </ul>
  )
}
