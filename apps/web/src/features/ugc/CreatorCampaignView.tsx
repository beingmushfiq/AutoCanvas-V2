import { ChevronLeft } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { Submissions } from './CampaignPage.tsx'
import { FilePicker } from './FileThumb.tsx'
import { LicenceTerms } from './ParticipantPanel.tsx'
import { money, uploadUgcFile, useMyCampaign, useUgcAction, useUgcCatalog } from './ugcApi.ts'

/** What an invited creator sees: the brief, their licence terms, their submissions and payments. */
export function CreatorCampaignView({ id }: { id: string }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const data = useMyCampaign(active.id, id, true)
  const catalog = useUgcCatalog(active.id)
  const action = useUgcAction(active.id)
  const [agreed, setAgreed] = useState(false)
  useDocumentTitle(data.data?.campaign.name ?? t('ugc.creator.title'))
  if (data.isPending) return <LoadingState />
  if (!data.data)
    return (
      <div className="p-8">
        <FormAlert error={data.error} />
      </div>
    )
  const { campaign: c, participation: p } = data.data
  const proposed = p.licences.find((l) => l.status === 'proposed')
  const current = p.licences.find((l) => l.status === 'active')
  const channel = (k: string) => catalog.data?.channels.find((x) => x.key === k)?.label ?? k
  const respond = (accept: boolean) =>
    action.mutate(async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/ugc/my/campaigns/{campaignId}/respond', {
          params: { path: { workspaceId: active.id, campaignId: c.id } },
          body: { accept },
        }),
      ),
    )

  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-5 px-4 py-6 md:px-8 md:py-8">
      <Link
        to="/ugc-studio"
        className="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
      >
        <ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('ugc.creator.title')}
      </Link>
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">{c.name}</h1>
        <p className="text-sm text-fg-muted">
          {c.brand.name}
          {c.deadline &&
            ` · ${t('ugc.due', { date: new Date(c.deadline).toLocaleDateString(i18n.language, { dateStyle: 'medium' }) })}`}
          {p.fee != null &&
            ` · ${t('ugc.feeIs', { fee: money(p.fee, c.currency, i18n.language) })}`}
        </p>
      </div>
      <FormAlert error={action.error} />
      {p.status === 'invited' && (
        <Notice
          action={
            <div className="flex gap-2">
              <Button
                size="sm"
                variant="primary"
                loading={action.isPending}
                onClick={() => respond(true)}
              >
                {t('ugc.creator.accept')}
              </Button>
              <Button size="sm" variant="ghost" onClick={() => respond(false)}>
                {t('ugc.creator.decline')}
              </Button>
            </div>
          }
        >
          {t('ugc.creator.invited', { brand: c.brand.name })}
        </Notice>
      )}

      <Card title={t('ugc.creator.brief')}>
        <dl className="flex flex-col gap-3 text-sm">
          {(
            [
              ['objective', c.objective],
              ['audience', c.audience],
              ['product', c.product],
            ] as const
          ).map(
            ([k, v]) =>
              v && (
                <div key={k}>
                  <dt className="font-medium">{t(`ugc.brief.${k}`)}</dt>
                  <dd className="whitespace-pre-wrap text-fg-muted">{v}</dd>
                </div>
              ),
          )}
          {c.key_messages.length > 0 && (
            <div>
              <dt className="font-medium">{t('ugc.brief.keyMessages')}</dt>
              <dd>
                <ul className="list-disc ps-5 text-fg-muted">
                  {c.key_messages.map((m) => (
                    <li key={m}>{m}</li>
                  ))}
                </ul>
              </dd>
            </div>
          )}
          <div>
            <dt className="font-medium">{t('ugc.brief.deliverables')}</dt>
            <dd className="text-fg-muted">
              {c.deliverables.map((d, i) => (
                <span key={i} className="block">
                  {d.quantity} × {t(`ugc.brief.${d.kind}`)}
                  {d.duration_seconds ? `, ${d.duration_seconds}s` : ''}
                  {d.aspect_ratio ? `, ${d.aspect_ratio}` : ''}
                  {d.notes ? ` — ${d.notes}` : ''}
                </span>
              ))}
            </dd>
          </div>
          {c.creator_brief && (
            <div>
              <dt className="font-medium">{t('ugc.brief.creatorBriefLabel')}</dt>
              <dd className="whitespace-pre-wrap text-fg-muted">{c.creator_brief}</dd>
            </div>
          )}
        </dl>
        <p className="mt-3 text-xs text-fg-muted">{t('ugc.creator.honesty')}</p>
      </Card>

      <Card title={t('ugc.licence.title')}>
        {proposed ? (
          <div className="flex flex-col gap-3">
            <p className="text-sm">{t('ugc.creator.reviewTerms')}</p>
            <LicenceTerms licence={proposed} channelLabel={channel} />
            <label className="flex items-start gap-2 text-sm">
              <input
                type="checkbox"
                className="mt-0.5 size-4 accent-(--accent)"
                checked={agreed}
                onChange={() => setAgreed(!agreed)}
              />
              {t('ugc.creator.agree', { brand: c.brand.name })}
            </label>
            <div>
              <Button
                variant="primary"
                loading={action.isPending}
                unavailableReason={agreed ? undefined : t('ugc.creator.tickFirst')}
                onClick={() =>
                  action.mutate(async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/ugc/licences/{licenceId}/accept', {
                        params: { path: { workspaceId: active.id, licenceId: proposed.id } },
                      }),
                    ),
                  )
                }
              >
                {t('ugc.creator.acceptTerms')}
              </Button>
            </div>
          </div>
        ) : current ? (
          <LicenceTerms licence={current} channelLabel={channel} />
        ) : (
          <p className="text-sm text-fg-muted">{t('ugc.creator.noTerms')}</p>
        )}
      </Card>

      {p.status === 'accepted' && (
        <Card title={t('ugc.creator.yourSubmissions')}>
          <div className="flex flex-col gap-4">
            <Submissions campaignId={c.id} />
            {c.status === 'open' && <SubmitForm campaignId={c.id} paid={(p.fee ?? 0) > 0} />}
          </div>
        </Card>
      )}

      {p.milestones.length > 0 && (
        <Card title={t('ugc.milestones.title')}>
          <ul className="flex flex-col gap-1 text-sm">
            {p.milestones.map((m) => (
              <li key={m.id}>
                {m.label} · {money(m.amount, m.currency, i18n.language)} ·{' '}
                {t(`ugc.milestones.status.${m.status}`)}
                {m.paid_on &&
                  ` (${new Date(m.paid_on).toLocaleDateString(i18n.language, { dateStyle: 'medium' })})`}
              </li>
            ))}
          </ul>
          <p className="mt-2 text-xs text-fg-muted">{t('ugc.creator.paymentsNote')}</p>
        </Card>
      )}
    </div>
  )
}

function SubmitForm({ campaignId, paid }: { campaignId: string; paid: boolean }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const catalog = useUgcCatalog(active.id)
  const action = useUgcAction(active.id)
  const [file, setFile] = useState<string | null>(null)
  const [f, setF] = useState({
    title: '',
    content_class: 'authentic',
    disclosure: paid ? '#ad' : '',
    is_testimonial: false,
    substantiation: '',
    note: '',
  })
  const [key, setKey] = useState(0)
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/ugc/my/campaigns/{campaignId}/deliverables', {
            params: { path: { workspaceId: active.id, campaignId } },
            body: {
              title: f.title,
              media_asset_id: file ?? '',
              content_class: f.content_class as 'authentic',
              disclosure: f.disclosure || null,
              is_testimonial: f.is_testimonial,
              substantiation: f.substantiation || null,
              note: f.note || null,
            },
          }),
        ),
      {
        onSuccess: () => {
          setFile(null)
          setF((x) => ({ ...x, title: '', note: '' }))
          setKey((k) => k + 1)
        },
      },
    )
  }

  return (
    <form
      key={key}
      noValidate
      onSubmit={submit}
      className="flex flex-col gap-3 border-t border-border pt-4"
    >
      <h3 className="font-medium">{t('ugc.creator.submitNew')}</h3>
      <FilePicker
        label={t('ugc.creator.file')}
        accept="image/*,video/mp4,video/quicktime,video/webm"
        upload={(fileObj, prog) => uploadUgcFile(active.id, fileObj, campaignId, prog)}
        onUploaded={(id) => setFile(id)}
      />
      {errors.media_asset_id && <p className="text-xs text-danger">{errors.media_asset_id[0]}</p>}
      <TextField
        label={t('ugc.creator.title_')}
        value={f.title}
        maxLength={160}
        onChange={(e) => setF({ ...f, title: e.target.value })}
        error={errors.title?.[0]}
      />
      <NativeSelect
        label={t('ugc.creator.howMade')}
        value={f.content_class}
        onChange={(e) => setF({ ...f, content_class: e.target.value })}
        options={(catalog.data?.content_classes ?? []).map((c) => ({
          value: c.key,
          label: c.label,
        }))}
      />
      <TextField
        label={t('ugc.creator.disclosure')}
        hint={t('ugc.creator.disclosureHint')}
        value={f.disclosure}
        maxLength={120}
        onChange={(e) => setF({ ...f, disclosure: e.target.value })}
        error={errors.disclosure?.[0]}
      />
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          className="size-4 accent-(--accent)"
          checked={f.is_testimonial}
          onChange={() => setF({ ...f, is_testimonial: !f.is_testimonial })}
        />
        {t('ugc.creator.isTestimonial')}
      </label>
      {f.is_testimonial && (
        <TextArea
          label={t('ugc.creator.substantiation')}
          hint={t('ugc.creator.substantiationHint')}
          rows={2}
          value={f.substantiation}
          onChange={(e) => setF({ ...f, substantiation: e.target.value })}
          error={errors.substantiation?.[0]}
        />
      )}
      <TextArea
        label={t('ugc.creator.note')}
        rows={2}
        value={f.note}
        onChange={(e) => setF({ ...f, note: e.target.value })}
      />
      {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
      <div>
        <Button
          type="submit"
          variant="primary"
          loading={action.isPending}
          unavailableReason={
            !file
              ? t('ugc.creator.uploadFirst')
              : f.title.trim() === ''
                ? t('ugc.creator.titleFirst')
                : undefined
          }
        >
          {t('ugc.creator.submit')}
        </Button>
      </div>
    </form>
  )
}
