import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { FilePicker } from './FileThumb.tsx'
import {
  money,
  uploadUgcFile,
  useUgcAction,
  useUgcCatalog,
  type Campaign,
  type Licence,
  type Milestone,
  type Participant,
} from './ugcApi.ts'

const words = (s: string) =>
  s
    .split(',')
    .map((x) => x.trim())
    .filter(Boolean)

/** One creator in a campaign: invitation, licence, releases and payment milestones. */
export function ParticipantPanel({
  campaign,
  participant,
}: {
  campaign: Campaign
  participant: Participant
}) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const action = useUgcAction(active.id)
  const catalog = useUgcCatalog(active.id)
  const [dialog, setDialog] = useState<
    'licence' | 'release' | 'milestone' | { pay: Milestone } | null
  >(null)
  const licence = participant.licences[0] ?? null
  const label = (list: 'channels' | 'release_kinds', key: string) =>
    catalog.data?.[list].find((x) => x.key === key)?.label ?? key

  return (
    <section
      aria-labelledby={`p-${participant.id}`}
      className="flex flex-col gap-3 rounded-card border border-border bg-surface p-4"
    >
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h3 id={`p-${participant.id}`} className="font-medium">
            {participant.creator.name}
          </h3>
          <p className="text-xs text-fg-muted">
            {[participant.creator.handle, participant.creator.email].filter(Boolean).join(' · ')}
            {' · '}
            {participant.fee != null
              ? t('ugc.feeIs', { fee: money(participant.fee, campaign.currency, i18n.language) })
              : t('ugc.noFee')}
            {participant.creator.joined === false && ` · ${t('ugc.awaitingAccount')}`}
          </p>
        </div>
        <StatusBadge
          tone={
            participant.status === 'accepted'
              ? 'success'
              : participant.status === 'invited'
                ? 'pending'
                : 'info'
          }
        >
          {t(`ugc.participant.${participant.status}`)}
        </StatusBadge>
      </div>

      <div className="rounded-control bg-surface-muted p-3 text-sm">
        <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
          <span className="font-medium">{t('ugc.licence.title')}</span>
          {licence && (
            <StatusBadge
              tone={
                licence.current ? 'success' : licence.status === 'proposed' ? 'warning' : 'danger'
              }
            >
              {licence.current
                ? t('ugc.licence.current')
                : licence.status === 'proposed'
                  ? t('ugc.licence.waiting')
                  : t('ugc.licence.notCurrent')}
            </StatusBadge>
          )}
        </div>
        {licence ? (
          <LicenceTerms licence={licence} channelLabel={(k) => label('channels', k)} />
        ) : (
          <p className="text-fg-muted">{t('ugc.licence.none')}</p>
        )}
        <div className="mt-2 flex flex-wrap gap-2">
          <Button size="sm" onClick={() => setDialog('licence')}>
            {licence ? t('ugc.licence.newTerms') : t('ugc.licence.propose')}
          </Button>
          {licence && licence.status !== 'revoked' && (
            <Button
              size="sm"
              variant="ghost"
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST('/workspaces/{workspaceId}/ugc/licences/{licenceId}/revoke', {
                      params: { path: { workspaceId: active.id, licenceId: licence.id } },
                      body: { reason: 'Revoked by the brand team' },
                    }),
                  ),
                )
              }
            >
              {t('ugc.licence.revoke')}
            </Button>
          )}
        </div>
      </div>

      <div className="grid gap-3 md:grid-cols-2">
        <div className="text-sm">
          <p className="mb-1 font-medium">{t('ugc.releases.title')}</p>
          {participant.releases.length === 0 ? (
            <p className="text-fg-muted">{t('ugc.releases.none')}</p>
          ) : (
            <ul className="flex flex-col gap-1">
              {participant.releases.map((r) => (
                <li key={r.id}>
                  {label('release_kinds', r.kind)}: {r.subject}
                  {r.evidence?.url && (
                    <>
                      {' '}
                      ·{' '}
                      <a
                        href={r.evidence.url}
                        target="_blank"
                        rel="noreferrer"
                        className="text-accent underline-offset-2 hover:underline"
                      >
                        {t('ugc.viewFile')}
                      </a>
                    </>
                  )}
                </li>
              ))}
            </ul>
          )}
          <Button size="sm" variant="ghost" className="mt-1" onClick={() => setDialog('release')}>
            {t('ugc.releases.add')}
          </Button>
        </div>
        <div className="text-sm">
          <p className="mb-1 font-medium">{t('ugc.milestones.title')}</p>
          {participant.milestones.length === 0 ? (
            <p className="text-fg-muted">{t('ugc.milestones.none')}</p>
          ) : (
            <ul className="flex flex-col gap-1">
              {participant.milestones.map((m) => (
                <li key={m.id} className="flex flex-wrap items-center gap-2">
                  <span>
                    {m.label} · {money(m.amount, m.currency, i18n.language)}
                  </span>
                  <span className={m.status === 'paid_external' ? 'text-success' : 'text-fg-muted'}>
                    {t(`ugc.milestones.status.${m.status}`)}
                    {m.payment_reference ? ` (${m.payment_reference})` : ''}
                  </span>
                  {m.status === 'planned' && (
                    <Button size="sm" variant="ghost" onClick={() => setDialog({ pay: m })}>
                      {t('ugc.milestones.markPaid')}
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}
          <Button size="sm" variant="ghost" className="mt-1" onClick={() => setDialog('milestone')}>
            {t('ugc.milestones.add')}
          </Button>
        </div>
      </div>
      <FormAlert error={action.error} />

      {dialog === 'licence' && (
        <LicenceDialog
          campaign={campaign}
          participant={participant}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'release' && (
        <ReleaseDialog
          campaign={campaign}
          participant={participant}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'milestone' && (
        <MilestoneDialog
          campaign={campaign}
          participant={participant}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog !== null && typeof dialog === 'object' && (
        <PayDialog milestone={dialog.pay} onClose={() => setDialog(null)} />
      )}
    </section>
  )
}

export function LicenceTerms({
  licence,
  channelLabel,
}: {
  licence: Licence
  channelLabel: (key: string) => string
}) {
  const { t, i18n } = useTranslation()
  const d = (iso: string) =>
    new Date(iso).toLocaleDateString(i18n.language, { dateStyle: 'medium' })
  const extras = [
    licence.paid_usage && t('ugc.licence.paid'),
    licence.whitelisting && t('ugc.licence.whitelisting'),
    licence.edits_allowed && t('ugc.licence.edits'),
    licence.sublicensing && t('ugc.licence.sublicensing'),
    licence.exclusive_until && t('ugc.licence.exclusive', { date: d(licence.exclusive_until) }),
  ].filter(Boolean)
  return (
    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-sm">
      <dt className="text-fg-muted">{t('ugc.licence.channels')}</dt>
      <dd>{licence.channels.map(channelLabel).join(', ')}</dd>
      <dt className="text-fg-muted">{t('ugc.licence.territories')}</dt>
      <dd>
        {licence.territories.map((x) => (x === 'worldwide' ? t('ugc.worldwide') : x)).join(', ')}
      </dd>
      <dt className="text-fg-muted">{t('ugc.licence.period')}</dt>
      <dd>
        {d(licence.starts_on)} – {d(licence.ends_on)}
      </dd>
      {extras.length > 0 && (
        <>
          <dt className="text-fg-muted">{t('ugc.licence.also')}</dt>
          <dd>{extras.join(', ')}</dd>
        </>
      )}
      {licence.accepted_at && (
        <>
          <dt className="text-fg-muted">{t('ugc.licence.agreed')}</dt>
          <dd>
            {t(`ugc.licence.method.${licence.acceptance_method ?? 'accepted_in_app'}`, {
              date: d(licence.accepted_at),
            })}
          </dd>
        </>
      )}
    </dl>
  )
}

function LicenceDialog({
  campaign,
  participant,
  onClose,
}: {
  campaign: Campaign
  participant: Participant
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const catalog = useUgcCatalog(active.id)
  const action = useUgcAction(active.id)
  const [f, setF] = useState(() => {
    const start = new Date()
    const end = new Date(start.getTime() + (campaign.rights.term_days ?? 365) * 86400_000)
    return {
      channels: campaign.rights.channels ?? [],
      territories: (campaign.rights.territories ?? ['worldwide']).join(', '),
      starts_on: start.toISOString().slice(0, 10),
      ends_on: end.toISOString().slice(0, 10),
      paid_usage: campaign.rights.paid_usage ?? false,
      whitelisting: false,
      edits_allowed: campaign.rights.edits_allowed ?? false,
      sublicensing: false,
      signed_outside: false,
      evidence: null as string | null,
    }
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/licences', {
            params: { path: { workspaceId: active.id, campaignId: campaign.id } },
            body: {
              creator_id: participant.creator.id,
              channels: f.channels,
              territories: words(f.territories),
              starts_on: f.starts_on,
              ends_on: f.ends_on,
              paid_usage: f.paid_usage,
              whitelisting: f.whitelisting,
              edits_allowed: f.edits_allowed,
              sublicensing: f.sublicensing,
              signed_outside: f.signed_outside,
              evidence_asset_id: f.evidence,
            },
          }),
        ),
      { onSuccess: onClose },
    )
  }
  const toggle = (
    k: 'paid_usage' | 'whitelisting' | 'edits_allowed' | 'sublicensing' | 'signed_outside',
  ) => setF((x) => ({ ...x, [k]: !x[k] }))

  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('ugc.licence.dialogTitle', { name: participant.creator.name })}
      description={t('ugc.licence.dialogNote')}
      className="w-[min(36rem,calc(100vw-2rem))]"
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <fieldset className="flex flex-wrap gap-x-4 gap-y-2">
          <legend className="mb-1 text-sm font-medium">{t('ugc.licence.channels')}</legend>
          {catalog.data?.channels.map((c) => (
            <label key={c.key} className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="size-4 accent-(--accent)"
                checked={f.channels.includes(c.key)}
                onChange={() =>
                  setF((x) => ({
                    ...x,
                    channels: x.channels.includes(c.key)
                      ? x.channels.filter((y) => y !== c.key)
                      : [...x.channels, c.key],
                  }))
                }
              />
              {c.label}
            </label>
          ))}
        </fieldset>
        {errors.channels && <p className="text-xs text-danger">{errors.channels[0]}</p>}
        <TextField
          label={t('ugc.licence.territories')}
          hint={t('ugc.territoryHint')}
          value={f.territories}
          onChange={(e) => setF((x) => ({ ...x, territories: e.target.value }))}
          error={errors.territories?.[0]}
        />
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('ugc.licence.starts')}
            type="date"
            value={f.starts_on}
            onChange={(e) => setF((x) => ({ ...x, starts_on: e.target.value }))}
          />
          <TextField
            label={t('ugc.licence.ends')}
            type="date"
            value={f.ends_on}
            onChange={(e) => setF((x) => ({ ...x, ends_on: e.target.value }))}
            error={errors.ends_on?.[0]}
          />
        </div>
        <div className="flex flex-wrap gap-x-5 gap-y-2">
          {(['paid_usage', 'whitelisting', 'edits_allowed', 'sublicensing'] as const).map((k) => (
            <label key={k} className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="size-4 accent-(--accent)"
                checked={f[k]}
                onChange={() => toggle(k)}
              />
              {t(`ugc.licence.toggle.${k}`)}
            </label>
          ))}
        </div>
        <label
          className="flex items-start gap-2 text-sm"
          aria-label={t('ugc.licence.signedOutside')}
        >
          <input
            type="checkbox"
            className="mt-0.5 size-4 accent-(--accent)"
            checked={f.signed_outside}
            onChange={() => toggle('signed_outside')}
          />
          <span>
            <span className="font-medium">{t('ugc.licence.signedOutside')}</span>
            <span className="block text-xs text-fg-muted">
              {t('ugc.licence.signedOutsideHint')}
            </span>
          </span>
        </label>
        {f.signed_outside && (
          <FilePicker
            label={t('ugc.licence.signedFile')}
            accept="application/pdf,image/*"
            upload={(file, prog) => uploadUgcFile(active.id, file, null, prog)}
            onUploaded={(id) => setF((x) => ({ ...x, evidence: id }))}
          />
        )}
        {errors.evidence_asset_id && (
          <p className="text-xs text-danger">{errors.evidence_asset_id[0]}</p>
        )}
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={action.isPending}>
            {f.signed_outside ? t('ugc.licence.record') : t('ugc.licence.send')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function ReleaseDialog({
  campaign,
  participant,
  onClose,
}: {
  campaign: Campaign
  participant: Participant
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const catalog = useUgcCatalog(active.id)
  const action = useUgcAction(active.id)
  const [kind, setKind] = useState('talent')
  const [subject, setSubject] = useState(participant.creator.name)
  const [evidence, setEvidence] = useState<string | null>(null)
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()} title={t('ugc.releases.add')}>
      <form
        noValidate
        className="flex flex-col gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          action.mutate(
            async () =>
              unwrap(
                await api.POST('/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/releases', {
                  params: { path: { workspaceId: active.id, campaignId: campaign.id } },
                  body: {
                    creator_id: participant.creator.id,
                    kind,
                    subject,
                    evidence_asset_id: evidence,
                  },
                }),
              ),
            { onSuccess: onClose },
          )
        }}
      >
        <NativeSelect
          label={t('ugc.releases.kind')}
          value={kind}
          onChange={(e) => setKind(e.target.value)}
          options={(catalog.data?.release_kinds ?? []).map((k) => ({
            value: k.key,
            label: k.label,
          }))}
        />
        <TextField
          label={t('ugc.releases.subject')}
          hint={t('ugc.releases.subjectHint')}
          value={subject}
          maxLength={160}
          onChange={(e) => setSubject(e.target.value)}
        />
        <FilePicker
          label={t('ugc.releases.file')}
          accept="application/pdf,image/*"
          upload={(file, prog) => uploadUgcFile(active.id, file, null, prog)}
          onUploaded={(id) => setEvidence(id)}
        />
        <FormAlert error={action.error} />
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

function MilestoneDialog({
  campaign,
  participant,
  onClose,
}: {
  campaign: Campaign
  participant: Participant
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useUgcAction(active.id)
  const [label, setLabel] = useState(t('ugc.milestones.defaultLabel'))
  const [amount, setAmount] = useState(participant.fee != null ? String(participant.fee / 100) : '')
  const [due, setDue] = useState('')
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('ugc.milestones.add')}
      description={t('ugc.milestones.note')}
    >
      <form
        noValidate
        className="flex flex-col gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          action.mutate(
            async () =>
              unwrap(
                await api.POST('/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/milestones', {
                  params: { path: { workspaceId: active.id, campaignId: campaign.id } },
                  body: {
                    creator_id: participant.creator.id,
                    label,
                    amount: Math.round(Number(amount) * 100),
                    due_on: due || null,
                  },
                }),
              ),
            { onSuccess: onClose },
          )
        }}
      >
        <TextField
          label={t('ugc.milestones.label')}
          value={label}
          maxLength={120}
          onChange={(e) => setLabel(e.target.value)}
        />
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('ugc.fee', { currency: campaign.currency })}
            type="number"
            min={0}
            step="0.01"
            value={amount}
            onChange={(e) => setAmount(e.target.value)}
          />
          <TextField
            label={t('ugc.milestones.due')}
            type="date"
            value={due}
            onChange={(e) => setDue(e.target.value)}
          />
        </div>
        <FormAlert error={action.error} />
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

function PayDialog({ milestone, onClose }: { milestone: Milestone; onClose: () => void }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const action = useUgcAction(active.id)
  const [reference, setReference] = useState('')
  const [evidence, setEvidence] = useState<string | null>(null)
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('ugc.milestones.payTitle', {
        label: milestone.label,
        amount: money(milestone.amount, milestone.currency, i18n.language),
      })}
      description={t('ugc.milestones.payNote')}
    >
      <form
        noValidate
        className="flex flex-col gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          action.mutate(
            async () =>
              unwrap(
                await api.PATCH('/workspaces/{workspaceId}/ugc/milestones/{milestoneId}', {
                  params: { path: { workspaceId: active.id, milestoneId: milestone.id } },
                  body: {
                    status: 'paid_external',
                    payment_reference: reference || null,
                    evidence_asset_id: evidence,
                  },
                }),
              ),
            { onSuccess: onClose },
          )
        }}
      >
        <TextField
          label={t('ugc.milestones.reference')}
          value={reference}
          maxLength={120}
          onChange={(e) => setReference(e.target.value)}
          error={errors.payment_reference?.[0]}
        />
        <FilePicker
          label={t('ugc.milestones.proof')}
          accept="application/pdf,image/*"
          upload={(file, prog) => uploadUgcFile(active.id, file, null, prog)}
          onUploaded={(id) => setEvidence(id)}
        />
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={action.isPending}>
            {t('ugc.milestones.markPaid')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}
