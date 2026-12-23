import { useQueryClient } from '@tanstack/react-query'
import { Sparkles, Star } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { aiKeys, useAiGenerations, useAiProviders } from '../ai/aiApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { PolicyNotice } from './LocalPresencePage.tsx'
import { ReviewCampaignsCard } from './ReviewCampaignsCard.tsx'
import {
  moderationTone,
  stars,
  useGbpAction,
  useGbpOverview,
  useGbpReview,
  useGbpReviews,
  type GbpOverview,
  type GbpReview,
  type ReviewFilters,
} from './gbpApi.ts'

/** Review inbox (LOCAL_PRESENCE_AND_REPUTATION.md §4–§5): drafts are separate from public replies. */
export function ReviewsPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.reviews.label'))
  const { active } = useWorkspace()
  const overview = useGbpOverview(active.id)
  const [params, setParams] = useSearchParams()
  const [filters, setFilters] = useState<ReviewFilters>({
    location: '',
    rating: '',
    unanswered: false,
    q: '',
  })
  const reviews = useGbpReviews(active.id, filters)
  const selected = params.get('review')

  if (!active.features.includes('gbp')) {
    return (
      <div className="page-frame">
        <EmptyState icon={Star} title={t('gbp.offTitle')} body={t('gbp.offBody')} />
      </div>
    )
  }
  if (overview.isPending) return <LoadingState />
  if (!overview.data)
    return (
      <div className="page-frame">
        <FormAlert error={overview.error} />
      </div>
    )
  const o = overview.data
  const s = o.summary
  const managed = o.locations.filter((l) => l.managed && l.verified)

  return (
    <div className="page-frame">
      <PageHeader
        title={t('nav.modules.reviews.label')}
        description={t('gbp.reviews.description')}
      />
      <PolicyNotice overview={o} />
      {!o.connection || managed.length === 0 ? (
        <EmptyState
          icon={Star}
          title={t('gbp.reviews.noneTitle')}
          body={t('gbp.reviews.noneBody')}
          action={
            <Button asChild size="sm">
              <Link to="/local-presence">{t('gbp.reviews.openLocal')}</Link>
            </Button>
          }
        />
      ) : (
        <>
          <dl className="mb-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
            {[
              [t('gbp.reviews.stats.count'), s.count.toLocaleString(i18n.language)],
              [
                t('gbp.reviews.stats.average'),
                s.average === null ? '—' : s.average.toLocaleString(i18n.language),
              ],
              [
                t('gbp.reviews.stats.replyRate'),
                s.reply_rate === null ? '—' : `${Math.round(s.reply_rate * 100)}%`,
              ],
              [
                t('gbp.reviews.stats.replyTime'),
                s.median_reply_hours === null
                  ? '—'
                  : t('gbp.reviews.stats.hours', {
                      hours: s.median_reply_hours.toLocaleString(i18n.language),
                    }),
              ],
            ].map(([label, value]) => (
              <div key={label} className="rounded-card border border-border bg-surface p-3">
                <dt className="text-xs text-fg-muted">{label}</dt>
                <dd className="text-xl font-semibold tabular-nums">{value}</dd>
              </div>
            ))}
          </dl>
          <p className="mb-5 text-xs text-fg-muted">{t('gbp.reviews.statsNote')}</p>
          <div className="mb-4 flex flex-wrap items-end gap-3">
            <div className="w-56">
              <NativeSelect
                label={t('gbp.reviews.location')}
                value={filters.location}
                onChange={(e) => setFilters({ ...filters, location: e.target.value })}
                options={[
                  { value: '', label: t('gbp.reviews.allLocations') },
                  ...managed.map((l) => ({ value: l.id, label: l.title })),
                ]}
              />
            </div>
            <div className="w-36">
              <NativeSelect
                label={t('gbp.reviews.rating')}
                value={filters.rating}
                onChange={(e) => setFilters({ ...filters, rating: e.target.value })}
                options={[
                  { value: '', label: t('gbp.reviews.anyRating') },
                  ...[5, 4, 3, 2, 1].map((n) => ({
                    value: String(n),
                    label: t('gbp.reviews.starsLabel', { count: n }),
                  })),
                ]}
              />
            </div>
            <div className="w-56">
              <TextField
                label={t('gbp.reviews.search')}
                type="search"
                value={filters.q}
                onChange={(e) => setFilters({ ...filters, q: e.target.value })}
              />
            </div>
            <label className="flex h-10 items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={filters.unanswered}
                onChange={(e) => setFilters({ ...filters, unanswered: e.target.checked })}
              />
              {t('gbp.reviews.unanswered')}
            </label>
          </div>
          <div className="grid gap-5 lg:grid-cols-[22rem_minmax(0,1fr)]">
            <div className="flex flex-col gap-2">
              {reviews.isPending ? (
                <LoadingState />
              ) : (reviews.data ?? []).length === 0 ? (
                <p className="text-sm text-fg-muted">{t('gbp.reviews.empty')}</p>
              ) : (
                <ul className="flex flex-col gap-2">
                  {reviews.data?.map((r) => (
                    <li key={r.id}>
                      <button
                        type="button"
                        aria-current={selected === r.id ? 'true' : undefined}
                        onClick={() => setParams({ review: r.id }, { replace: true })}
                        className={cn(
                          'flex w-full flex-col gap-1 rounded-card border border-border bg-surface p-3 text-start hover:border-accent',
                          selected === r.id && 'border-accent',
                        )}
                      >
                        <span className="flex items-center justify-between gap-2 text-sm">
                          <span className="font-medium">
                            {r.reviewer_name ?? t('gbp.reviews.anonymous')}
                          </span>
                          <span
                            aria-label={t('gbp.reviews.starsLabel', { count: r.rating })}
                            className="text-warning"
                          >
                            {stars(r.rating)}
                          </span>
                        </span>
                        <span className="line-clamp-2 text-sm text-fg-muted">
                          {r.comment ?? t('gbp.reviews.noComment')}
                        </span>
                        <span className="text-xs text-fg-muted">
                          {r.location.title} ·{' '}
                          {new Date(r.reviewed_at).toLocaleDateString(i18n.language, {
                            dateStyle: 'medium',
                          })}{' '}
                          ·{' '}
                          {r.provider_reply
                            ? t('gbp.reviews.replied')
                            : r.draft_status
                              ? t(`gbp.reviews.draftStatus.${r.draft_status}`)
                              : t('gbp.reviews.noReply')}
                          {r.sla_breached && (
                            <span className="ml-2 text-danger">
                              {t('gbp.reviewsExtra.overdue')}
                            </span>
                          )}
                        </span>
                        {(r.themes ?? []).length > 0 && (
                          <span className="flex flex-wrap gap-1 pt-0.5">
                            {(r.themes ?? []).map((tag) => (
                              <span
                                key={tag}
                                className="rounded bg-surface-muted px-1.5 py-0.5 font-mono text-[11px] text-fg-muted"
                              >
                                {tag}
                              </span>
                            ))}
                          </span>
                        )}
                      </button>
                    </li>
                  ))}
                </ul>
              )}
              {o.connection.fixture && <FixtureReview overview={o} />}
            </div>
            {selected ? (
              <ReviewPanel key={selected} id={selected} overview={o} />
            ) : (
              <EmptyState
                icon={Star}
                title={t('gbp.reviews.pickTitle')}
                body={t('gbp.reviews.pickBody')}
              />
            )}
          </div>
          <div className="mt-6">
            <ReviewCampaignsCard locations={managed} />
          </div>
        </>
      )}
    </div>
  )
}

function ReviewPanel({ id, overview: o }: { id: string; overview: GbpOverview }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const review = useGbpReview(active.id, id)
  if (!review.data) return review.isPending ? <LoadingState /> : <FormAlert error={review.error} />
  const r = review.data
  const when = (iso: string) =>
    new Date(iso).toLocaleString(i18n.language, { dateStyle: 'medium', timeStyle: 'short' })
  return (
    <div className="flex min-w-0 flex-col gap-4">
      <Card title={t('gbp.reviews.original')}>
        <div className="flex flex-col gap-2 text-sm">
          <p className="flex items-center justify-between gap-2">
            <span className="font-medium">{r.reviewer_name ?? t('gbp.reviews.anonymous')}</span>
            <span
              aria-label={t('gbp.reviews.starsLabel', { count: r.rating })}
              className="text-warning"
            >
              {stars(r.rating)}
            </span>
          </p>
          <p className="whitespace-pre-wrap">{r.comment ?? t('gbp.reviews.noComment')}</p>
          <p className="text-xs text-fg-muted">
            {r.location.title} · {when(r.reviewed_at)} ·{' '}
            {t('gbp.reviews.attribution', {
              date: new Date(r.retention_expires_at).toLocaleDateString(i18n.language, {
                dateStyle: 'medium',
              }),
            })}
          </p>
        </div>
      </Card>
      {r.provider_reply && <PublicReply review={r} />}
      <Composer review={r} overview={o} />
      {(r.events ?? []).length > 0 && (
        <Card title={t('gbp.reviews.history')}>
          <ul className="flex flex-col gap-1 text-xs">
            {r.events?.map((e, i) => (
              <li key={`${e.at}-${i}`}>
                <span className="text-fg-muted">{when(e.at)} · </span>
                {e.message}
                {e.actor ? ` · ${e.actor}` : ''}
              </li>
            ))}
          </ul>
        </Card>
      )}
    </div>
  )
}

function PublicReply({ review: r }: { review: GbpReview }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useGbpAction(active.id)
  const reply = r.provider_reply
  if (!reply) return null
  return (
    <Card title={t('gbp.reviews.publicReply')}>
      <div className="flex flex-col gap-2 text-sm">
        <StatusBadge tone={moderationTone[reply.state]}>
          {t(`gbp.reviews.moderation.${reply.state}`)}
        </StatusBadge>
        <p className="whitespace-pre-wrap">{reply.comment}</p>
        {reply.policy_reason && <p className="text-xs text-danger">{reply.policy_reason}</p>}
        {r.sent?.consent_by && (
          <p className="text-xs text-fg-muted">
            {t('gbp.reviews.sentBy', { name: r.sent.consent_by })}
          </p>
        )}
        <FormAlert error={action.error} />
        {can('review.reply') && (
          <div>
            <Button
              size="sm"
              variant="ghost"
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.DELETE(
                      '/workspaces/{workspaceId}/local-presence/reviews/{reviewId}/reply',
                      { params: { path: { workspaceId: active.id, reviewId: r.id } } },
                    ),
                  ),
                )
              }
            >
              {t('gbp.reviews.deleteReply')}
            </Button>
          </div>
        )}
      </div>
    </Card>
  )
}

/** Draft, check, approve, then send with explicit consent: four separate steps. */
function Composer({ review: r, overview: o }: { review: GbpReview; overview: GbpOverview }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useGbpAction(active.id)
  const [text, setText] = useState(r.draft?.text ?? '')
  const [consent, setConsent] = useState(false)
  const draft = r.draft
  const blocked: { code: string; severity: string; message: string }[] =
    action.error instanceof ApiError && Array.isArray(action.error.details.checks)
      ? (action.error.details.checks as { code: string; severity: string; message: string }[])
      : []
  const checks = blocked.length > 0 ? blocked : (draft?.checks ?? [])
  const brandId = o.locations.find((l) => l.id === r.location.id)?.brand_id ?? null
  const reply = can('review.reply')

  return (
    <Card title={r.provider_reply ? t('gbp.reviews.replaceReply') : t('gbp.reviews.writeReply')}>
      <div className="flex flex-col gap-3">
        <p className="text-xs text-fg-muted">{t('gbp.reviews.composerNote')}</p>
        <TextArea
          label={t('gbp.reviews.draft')}
          rows={4}
          maxLength={4096}
          value={text}
          onChange={(e) => setText(e.target.value)}
        />
        <AiDraft review={r} brandId={brandId} onUse={setText} />
        {checks.length > 0 && (
          <ul className="flex flex-col gap-1 text-xs">
            {checks.map((c) => (
              <li key={c.code} className={c.severity === 'error' ? 'text-danger' : 'text-warning'}>
                {c.message}
              </li>
            ))}
          </ul>
        )}
        {blocked.length === 0 && <FormAlert error={action.error} />}
        <div className="flex flex-wrap gap-2">
          <Button
            loading={action.isPending}
            unavailableReason={text.trim() === '' ? t('gbp.reviews.writeFirst') : undefined}
            onClick={() =>
              action.mutate(async () =>
                unwrap(
                  await api.POST(
                    '/workspaces/{workspaceId}/local-presence/reviews/{reviewId}/drafts',
                    {
                      params: { path: { workspaceId: active.id, reviewId: r.id } },
                      body: { text },
                    },
                  ),
                ),
              )
            }
          >
            {t('gbp.reviews.saveDraft')}
          </Button>
          {reply && draft?.status === 'draft' && draft.text === text && (
            <Button
              variant="primary"
              loading={action.isPending}
              unavailableReason={
                draft.checks.some((c) => c.severity === 'error')
                  ? t('gbp.reviews.fixFirst')
                  : undefined
              }
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/local-presence/replies/{replyId}/approve',
                      { params: { path: { workspaceId: active.id, replyId: draft.id } } },
                    ),
                  ),
                )
              }
            >
              {t('gbp.reviews.approve')}
            </Button>
          )}
        </div>
        {draft?.status === 'approved' && (
          <div className="flex flex-col gap-2 rounded-control border border-border p-3">
            <p className="text-sm">
              {t('gbp.reviews.approvedBy', { name: draft.approved_by ?? '' })}
            </p>
            {reply ? (
              <>
                <label className="flex items-start gap-2 text-sm">
                  <input
                    type="checkbox"
                    className="mt-1"
                    checked={consent}
                    onChange={(e) => setConsent(e.target.checked)}
                  />
                  {t('gbp.reviews.consent')}
                </label>
                <div>
                  <Button
                    variant="primary"
                    loading={action.isPending}
                    unavailableReason={!consent ? t('gbp.reviews.consentFirst') : undefined}
                    onClick={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/local-presence/replies/{replyId}/send',
                            {
                              params: { path: { workspaceId: active.id, replyId: draft.id } },
                              body: { consent: true },
                            },
                          ),
                        ),
                      )
                    }
                  >
                    {t('gbp.reviews.send')}
                  </Button>
                </div>
              </>
            ) : (
              <p className="text-xs text-fg-muted">{t('gbp.reviews.waitingForSender')}</p>
            )}
          </div>
        )}
      </div>
    </Card>
  )
}

function AiDraft({
  review: r,
  brandId,
  onUse,
}: {
  review: GbpReview
  brandId: string | null
  onUse: (text: string) => void
}) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const providers = useAiProviders(active.id, can('content.create'))
  const generations = useAiGenerations(active.id)
  const queryClient = useQueryClient()
  const action = useGbpAction(active.id)
  const [jobId, setJobId] = useState<string | null>(null)
  const job = generations.data?.find((g) => g.id === jobId)
  const provider = providers.data?.find((p) => p.managed.available) ?? providers.data?.[0]
  if (!can('content.create')) return null
  return (
    <div className="flex flex-col gap-2">
      <div>
        <Button
          size="sm"
          variant="ghost"
          icon={<Sparkles aria-hidden className="size-4" />}
          loading={action.isPending || job?.status === 'queued' || job?.status === 'running'}
          unavailableReason={
            !brandId
              ? t('gbp.reviews.aiBrandFirst')
              : !provider
                ? t('gbp.reviews.aiUnavailable')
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
                      task_type: 'review_reply',
                      brand_id: brandId ?? '',
                      instructions: `Star rating: ${r.rating} of 5.${r.reviewer_name ? ` Reviewer's first name: ${r.reviewer_name.split(' ')[0]}.` : ''}`,
                      draft: r.comment ?? '(no text, rating only)',
                      variants: 1,
                      provider: provider?.key ?? '',
                      billing_mode: 'auto',
                    },
                  }),
                ).data,
              {
                onSuccess: (g) => {
                  setJobId((g as { id: string }).id)
                  void queryClient.invalidateQueries({ queryKey: aiKeys.generations(active.id) })
                },
              },
            )
          }
        >
          {t('gbp.reviews.aiDraft')}
        </Button>
      </div>
      {job?.status === 'failed' && (
        <FormAlert message={job.error?.message ?? t('states.errorTitle')} />
      )}
      {job?.outputs[0] && (
        <div className="flex flex-col gap-1 rounded-control border border-border p-2 text-sm">
          <p className="text-xs text-fg-muted">{t('gbp.reviews.aiSuggestion')}</p>
          <p className="whitespace-pre-wrap">{job.outputs[0].text}</p>
          <div>
            <Button size="sm" onClick={() => onUse(job.outputs[0]?.text ?? '')}>
              {t('gbp.reviews.useSuggestion')}
            </Button>
          </div>
        </div>
      )}
    </div>
  )
}

function FixtureReview({ overview: o }: { overview: GbpOverview }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useGbpAction(active.id)
  const managed = o.locations.filter((l) => l.managed && l.verified)
  const [f, setF] = useState({ location_id: managed[0]?.id ?? '', rating: '5', comment: '' })
  if (!can('location.manage')) return null
  return (
    <details className="mt-3 rounded-card border border-border p-3">
      <summary className="cursor-pointer text-sm font-medium">{t('gbp.fixture.title')}</summary>
      <form
        noValidate
        className="mt-3 flex flex-col gap-2"
        onSubmit={(e) => {
          e.preventDefault()
          action.mutate(
            async () =>
              unwrap(
                await api.POST('/workspaces/{workspaceId}/local-presence/fixture/reviews', {
                  params: { path: { workspaceId: active.id } },
                  body: {
                    location_id: f.location_id,
                    rating: Number(f.rating),
                    comment: f.comment || null,
                  },
                }),
              ),
            { onSuccess: () => setF({ ...f, comment: '' }) },
          )
        }}
      >
        <NativeSelect
          label={t('gbp.reviews.location')}
          value={f.location_id}
          onChange={(e) => setF({ ...f, location_id: e.target.value })}
          options={managed.map((l) => ({ value: l.id, label: l.title }))}
        />
        <NativeSelect
          label={t('gbp.reviews.rating')}
          value={f.rating}
          onChange={(e) => setF({ ...f, rating: e.target.value })}
          options={[5, 4, 3, 2, 1].map((n) => ({
            value: String(n),
            label: t('gbp.reviews.starsLabel', { count: n }),
          }))}
        />
        <TextArea
          label={t('gbp.fixture.comment')}
          rows={2}
          value={f.comment}
          onChange={(e) => setF({ ...f, comment: e.target.value })}
        />
        <FormAlert error={action.error} />
        <div>
          <Button type="submit" size="sm" loading={action.isPending}>
            {t('gbp.fixture.add')}
          </Button>
        </div>
      </form>
    </details>
  )
}
