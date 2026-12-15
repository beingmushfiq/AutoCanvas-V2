import { ChevronLeft } from 'lucide-react'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { FilePicker } from './FileThumb.tsx'
import {
  deliverableTone,
  uploadUgcFile,
  useDeliverable,
  useUgcAction,
  type UgcFile,
} from './ugcApi.ts'

const clock = (s: number) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`

/** Review studio (UGC_CREATION.md §7): every version, time-stamped comments and the decision. */
export function DeliverablePage() {
  const { deliverableId = '' } = useParams()
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const manager = can('ugc.manage')
  const deliverable = useDeliverable(active.id, deliverableId)
  const action = useUgcAction(active.id)
  const [shown, setShown] = useState<string | null>(null)
  const [comment, setComment] = useState('')
  const [atTime, setAtTime] = useState<number | null>(null)
  const [decision, setDecision] = useState<'request-changes' | 'reject' | null>(null)
  const [message, setMessage] = useState('')
  const [revision, setRevision] = useState<string | null>(null)
  const video = useRef<HTMLVideoElement>(null)
  useDocumentTitle(deliverable.data?.title ?? t('nav.modules.ugcStudio.label'))
  if (deliverable.isPending) return <LoadingState />
  if (!deliverable.data)
    return (
      <div className="p-8">
        <FormAlert error={deliverable.error} />
      </div>
    )
  const d = deliverable.data
  const revisions = d.revisions ?? []
  const current = revisions.find((r) => r.id === shown) ?? d.current_revision
  const path = { params: { path: { workspaceId: active.id, deliverableId: d.id } } }
  const date = (iso: string) =>
    new Date(iso).toLocaleString(i18n.language, { dateStyle: 'medium', timeStyle: 'short' })

  return (
    <div className="mx-auto flex w-full max-w-5xl flex-col gap-4 px-4 py-6 md:px-8 md:py-8">
      <Link
        to={`/ugc-studio/campaigns/${d.campaign_id}${manager ? '?tab=submissions' : ''}`}
        className="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
      >
        <ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('ugc.backToCampaign')}
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">{d.title}</h1>
          <p className="text-sm text-fg-muted">
            {d.creator.name} · {t(`ugc.classes.${d.content_class}`)}
            {d.disclosure && ` · ${t('ugc.disclosureIs', { text: d.disclosure })}`}
            {d.in_library && ` · ${t('ugc.inLibrary')}`}
          </p>
        </div>
        <StatusBadge tone={deliverableTone[d.status]}>
          {t(`ugc.deliverableStatus.${d.status}`)}
        </StatusBadge>
      </div>
      <FormAlert error={action.error} />

      <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div className="flex flex-col gap-4">
          <Preview file={current?.file ?? null} videoRef={video} />
          {d.is_testimonial && (
            <Notice>{t('ugc.testimonialNote', { text: d.substantiation ?? '' })}</Notice>
          )}
          {manager && d.status === 'submitted' && (
            <Card title={t('ugc.review.decide')}>
              {(d.approval_problems ?? []).length > 0 && (
                <ul className="mb-3 flex list-disc flex-col gap-1 ps-5 text-sm text-warning">
                  {d.approval_problems?.map((p) => (
                    <li key={p}>{p}</li>
                  ))}
                </ul>
              )}
              <div className="flex flex-wrap gap-2">
                <Button
                  variant="primary"
                  loading={action.isPending}
                  unavailableReason={
                    (d.approval_problems ?? []).length > 0
                      ? t('ugc.review.resolveFirst')
                      : undefined
                  }
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST(
                          '/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}/approve',
                          path,
                        ),
                      ),
                    )
                  }
                >
                  {t('ugc.review.approve')}
                </Button>
                <Button onClick={() => setDecision('request-changes')}>
                  {t('ugc.review.requestChanges')}
                </Button>
                <Button variant="ghost" onClick={() => setDecision('reject')}>
                  {t('ugc.review.decline')}
                </Button>
              </div>
            </Card>
          )}
          {manager && d.status === 'approved' && !d.in_library && (
            <Notice
              action={
                <Button
                  size="sm"
                  variant="primary"
                  loading={action.isPending}
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST(
                          '/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}/add-to-library',
                          path,
                        ),
                      ),
                    )
                  }
                >
                  {t('ugc.review.addToLibrary')}
                </Button>
              }
            >
              {t('ugc.review.libraryNote')}
            </Notice>
          )}
          {!manager && d.status === 'changes_requested' && (
            <Card title={t('ugc.review.sendNew')}>
              <div className="flex flex-col gap-3">
                <FilePicker
                  label={t('ugc.creator.file')}
                  accept="image/*,video/mp4,video/quicktime,video/webm"
                  upload={(file, prog) => uploadUgcFile(active.id, file, d.campaign_id, prog)}
                  onUploaded={(id) => setRevision(id)}
                />
                <div>
                  <Button
                    variant="primary"
                    loading={action.isPending}
                    unavailableReason={revision ? undefined : t('ugc.creator.uploadFirst')}
                    onClick={() =>
                      revision &&
                      action.mutate(async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}/revisions',
                            { ...path, body: { media_asset_id: revision, note: null } },
                          ),
                        ),
                      )
                    }
                  >
                    {t('ugc.review.sendVersion')}
                  </Button>
                </div>
              </div>
            </Card>
          )}
        </div>

        <div className="flex flex-col gap-4">
          <Card title={t('ugc.review.versions')}>
            <ol className="flex flex-col gap-1 text-sm">
              {revisions.map((r) => (
                <li key={r.id}>
                  <button
                    type="button"
                    onClick={() => setShown(r.id)}
                    aria-current={r.id === current?.id ? 'true' : undefined}
                    className="w-full rounded-control px-2 py-1 text-start hover:bg-surface-muted aria-[current=true]:bg-accent/12 aria-[current=true]:text-accent"
                  >
                    {t('ugc.version', { number: r.number })} · {date(r.submitted_at)}
                    {r.note && <span className="block text-xs text-fg-muted">{r.note}</span>}
                  </button>
                </li>
              ))}
            </ol>
          </Card>
          <Card title={t('ugc.review.comments')}>
            <ul className="mb-3 flex flex-col gap-2 text-sm">
              {(d.comments ?? []).length === 0 && (
                <li className="text-fg-muted">{t('ugc.review.noComments')}</li>
              )}
              {d.comments?.map((c) => (
                <li key={c.id}>
                  <span className="font-medium">{c.author ?? t('ugc.review.someone')}</span>
                  {c.at_seconds != null && (
                    <span className="ms-1 font-mono text-xs text-accent">
                      {clock(c.at_seconds)}
                    </span>
                  )}
                  <span className="block whitespace-pre-wrap">{c.body}</span>
                  <span className="block text-xs text-fg-muted">{date(c.created_at)}</span>
                </li>
              ))}
            </ul>
            <form
              className="flex flex-col gap-2"
              onSubmit={(e) => {
                e.preventDefault()
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST(
                        '/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}/comments',
                        { ...path, body: { body: comment, at_seconds: atTime } },
                      ),
                    ),
                  {
                    onSuccess: () => {
                      setComment('')
                      setAtTime(null)
                    },
                  },
                )
              }}
            >
              <TextArea
                label={t('ugc.review.addComment')}
                rows={2}
                value={comment}
                onChange={(e) => setComment(e.target.value)}
              />
              {current?.file?.mime_type?.startsWith('video/') && (
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() => setAtTime(Math.floor(video.current?.currentTime ?? 0))}
                >
                  {atTime === null
                    ? t('ugc.review.atCurrentTime')
                    : t('ugc.review.atTime', { time: clock(atTime) })}
                </Button>
              )}
              <div>
                <Button
                  type="submit"
                  size="sm"
                  loading={action.isPending}
                  unavailableReason={comment.trim() === '' ? t('ugc.review.writeFirst') : undefined}
                >
                  {t('ugc.review.post')}
                </Button>
              </div>
            </form>
          </Card>
        </div>
      </div>

      <Dialog
        open={decision !== null}
        onOpenChange={(o) => !o && setDecision(null)}
        title={decision === 'reject' ? t('ugc.review.declineTitle') : t('ugc.review.changesTitle')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setDecision(null)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant={decision === 'reject' ? 'danger' : 'primary'}
              loading={action.isPending}
              unavailableReason={message.trim().length < 3 ? t('ugc.review.writeFirst') : undefined}
              onClick={() =>
                decision &&
                action.mutate(
                  async () =>
                    decision === 'reject'
                      ? unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}/reject',
                            { ...path, body: { message } },
                          ),
                        )
                      : unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}/request-changes',
                            { ...path, body: { message } },
                          ),
                        ),
                  {
                    onSuccess: () => {
                      setDecision(null)
                      setMessage('')
                    },
                  },
                )
              }
            >
              {decision === 'reject' ? t('ugc.review.decline') : t('ugc.review.requestChanges')}
            </Button>
          </>
        }
      >
        <TextArea
          label={t('ugc.review.messageLabel')}
          rows={3}
          value={message}
          onChange={(e) => setMessage(e.target.value)}
        />
      </Dialog>
    </div>
  )
}

function Preview({
  file,
  videoRef,
}: {
  file: UgcFile | null
  videoRef: React.RefObject<HTMLVideoElement | null>
}) {
  const { t } = useTranslation()
  if (!file) return null
  if (file.status === 'processing' || file.status === 'pending')
    return <Notice>{t('ugc.checking')}</Notice>
  if (file.status !== 'ready')
    return (
      <Notice tone="warning">{t('ugc.fileRejected', { reason: file.failure_reason ?? '' })}</Notice>
    )
  if (file.mime_type?.startsWith('video/')) {
    return (
      <video
        ref={videoRef}
        src={file.url ?? undefined}
        controls
        className="max-h-[70vh] w-full rounded-card bg-black"
        aria-label={file.filename}
      >
        <track kind="captions" label={t('ugc.noCaptions')} src="data:text/vtt,WEBVTT" default />
      </video>
    )
  }
  return (
    <img
      src={file.url ?? undefined}
      alt={file.filename}
      className="max-h-[70vh] w-full rounded-card object-contain bg-surface-muted"
    />
  )
}
