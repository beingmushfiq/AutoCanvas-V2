import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, Sparkles, Users } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

const TABS = ['contacts', 'deals', 'companies'] as const

/** Canonical AI-Native CRM Core (/crm): deterministic identity linking, pipelines, timeline & redacted AI brief. */
export function CrmPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.crm.label'))
  const { active } = useWorkspace()
  const [tab, setTab] = useState<(typeof TABS)[number]>('contacts')

  if (!active.features.includes('crm')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState icon={Users} title={t('crm.offTitle')} body={t('crm.offBody')} />
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-7xl px-4 py-7 md:px-8 md:py-9">
      <PageHeader
        eyebrow={t('nav.groups.growth')}
        title={t('nav.modules.crm.label')}
        description={t('crm.description')}
        actions={
          <a
            href={`/api/v1/workspaces/${active.id}/crm/contacts/export`}
            className="inline-flex h-8.5 items-center gap-1.5 rounded-control border border-border bg-surface px-3 text-[13px] font-medium text-fg shadow-card transition-colors hover:border-fg/25 hover:bg-surface-muted"
          >
            <Download aria-hidden className="size-4" />
            {t('crm.exportCsv')}
          </a>
        }
      />
      <Tabs
        label={t('nav.modules.crm.label')}
        value={tab}
        onValueChange={(v) => setTab(v as (typeof TABS)[number])}
        tabs={TABS.map((k) => ({
          value: k,
          label: t(`crm.tabs.${k}`),
          content:
            k !== tab ? null : k === 'contacts' ? (
              <ContactsTab />
            ) : k === 'deals' ? (
              <DealsTab />
            ) : (
              <CompaniesTab />
            ),
        }))}
      />
    </div>
  )
}

function ContactsTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const [selectedId, setSelectedId] = useState<string>('')
  const [fullName, setFullName] = useState('')
  const [email, setEmail] = useState('')
  const [phone, setPhone] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [note, setNote] = useState('')
  const [brief, setBrief] = useState<{
    score: number
    factors: string[]
    summary: string
    next_action: string
  } | null>(null)

  const contacts = useQuery({
    queryKey: ['workspaces', active.id, 'crm', 'contacts', q],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/crm/contacts', {
          params: { path: { workspaceId: active.id }, query: { q: q || undefined } },
        }),
      ).data,
  })

  const detail = useQuery({
    queryKey: ['workspaces', active.id, 'crm', 'contact', selectedId],
    enabled: selectedId !== '',
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/crm/contacts/{contactId}', {
          params: { path: { workspaceId: active.id, contactId: selectedId } },
        }),
      ).data,
  })

  async function createContact(e: FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      const res = unwrap(
        await api.POST('/workspaces/{workspaceId}/crm/contacts', {
          params: { path: { workspaceId: active.id } },
          body: {
            full_name: fullName,
            email: email.trim() || null,
            phone: phone.trim() || null,
          },
        }),
      )
      setFullName('')
      setEmail('')
      setPhone('')
      setSelectedId(res.data.id)
      await qc.invalidateQueries({ queryKey: ['workspaces', active.id, 'crm'] })
    } catch (err) {
      setError(err)
    }
  }

  async function addNote(e: FormEvent) {
    e.preventDefault()
    if (!selectedId || !note.trim()) return
    await api.POST('/workspaces/{workspaceId}/crm/contacts/{contactId}/timeline', {
      params: { path: { workspaceId: active.id, contactId: selectedId } },
      body: { type: 'note', summary: note.trim() },
    })
    setNote('')
    await qc.invalidateQueries({ queryKey: ['workspaces', active.id, 'crm'] })
  }

  async function runBrief() {
    if (!selectedId) return
    const res = unwrap(
      await api.POST('/workspaces/{workspaceId}/crm/contacts/{contactId}/ai-brief', {
        params: { path: { workspaceId: active.id, contactId: selectedId } },
      }),
    )
    setBrief(res.data)
  }

  return (
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
      <div className="flex flex-col gap-4">
        <Card title={t('crm.contacts.addTitle')}>
          <FormAlert error={error} />
          <form onSubmit={createContact} className="flex flex-col gap-2">
            <TextField
              label={t('crm.contacts.name')}
              value={fullName}
              onChange={(e) => setFullName(e.target.value)}
              required
            />
            <div className="grid gap-2 sm:grid-cols-2">
              <TextField
                label={t('crm.contacts.email')}
                value={email}
                onChange={(e) => setEmail(e.target.value)}
              />
              <TextField
                label={t('crm.contacts.phone')}
                value={phone}
                onChange={(e) => setPhone(e.target.value)}
              />
            </div>
            <div>
              <Button type="submit" disabled={!fullName.trim()}>
                {t('crm.contacts.create')}
              </Button>
            </div>
          </form>
        </Card>
        <TextField
          label={t('crm.contacts.search')}
          value={q}
          onChange={(e) => setQ(e.target.value)}
        />
        {contacts.isPending ? (
          <LoadingState />
        ) : (contacts.data ?? []).length === 0 ? (
          <p className="text-sm text-fg-muted">{t('crm.contacts.none')}</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {contacts.data?.map((c) => (
              <li key={c.id}>
                <button
                  type="button"
                  aria-label={c.full_name}
                  onClick={() => {
                    setSelectedId(c.id)
                    setBrief(null)
                  }}
                  className="flex w-full items-center justify-between rounded-card border border-border bg-surface p-3 text-start text-sm hover:border-accent"
                >
                  <div>
                    <p className="font-medium">{c.full_name}</p>
                    <p className="text-xs text-fg-muted">{c.email ?? c.phone ?? c.source ?? '—'}</p>
                  </div>
                  <div className="flex items-center gap-2">
                    <StatusBadge tone="info">{c.lifecycle}</StatusBadge>
                    <span className="text-xs font-semibold tabular-nums">{c.score}/100</span>
                  </div>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>

      <div>
        {!selectedId ? (
          <EmptyState
            icon={Users}
            title={t('crm.contacts.pickTitle')}
            body={t('crm.contacts.pickBody')}
          />
        ) : detail.isPending ? (
          <LoadingState />
        ) : detail.data ? (
          <div className="flex flex-col gap-4">
            <Card title={detail.data.full_name}>
              <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <p className="text-fg-muted">
                  {[detail.data.email, detail.data.phone].filter(Boolean).join(' · ') || '—'}
                </p>
                <Button
                  size="sm"
                  variant="secondary"
                  icon={<Sparkles aria-hidden className="size-4" />}
                  onClick={runBrief}
                >
                  {t('crm.contacts.aiBrief')}
                </Button>
              </div>
              {brief && (
                <div className="mt-3 rounded-control border border-border bg-surface-muted/70 p-3 text-sm">
                  <Notice>{t('crm.contacts.piiRedacted')}</Notice>
                  <p className="mt-2 font-medium">{brief.next_action}</p>
                  <p className="mt-1 text-xs text-fg-muted">{brief.summary}</p>
                </div>
              )}
              <div className="mt-3 flex flex-wrap gap-1.5">
                {detail.data.identities.map((id) => (
                  <span
                    key={id.id}
                    className="rounded bg-surface-muted px-2 py-0.5 font-mono text-xs text-fg-muted"
                  >
                    {id.channel}: {id.external_id}
                  </span>
                ))}
              </div>
            </Card>
            <Card title={t('crm.contacts.timeline')}>
              <form onSubmit={addNote} className="mb-3 flex gap-2">
                <div className="flex-1">
                  <TextField
                    label={t('crm.contacts.addNote')}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                  />
                </div>
                <div className="self-end">
                  <Button type="submit" disabled={!note.trim()}>
                    {t('crm.contacts.log')}
                  </Button>
                </div>
              </form>
              <ol className="flex flex-col divide-y divide-border text-sm">
                {detail.data.timeline.map((ev) => (
                  <li key={ev.id} className="py-2">
                    <p>{ev.summary}</p>
                    <p className="text-xs text-fg-muted">
                      {ev.type} · {ev.source}
                    </p>
                  </li>
                ))}
              </ol>
            </Card>
          </div>
        ) : null}
      </div>
    </div>
  )
}

function DealsTab() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [title, setTitle] = useState('')
  const [amount, setAmount] = useState('0')
  const [currency, setCurrency] = useState('USD')

  const pipelines = useQuery({
    queryKey: ['workspaces', active.id, 'crm', 'pipelines'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/crm/pipelines', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  const deals = useQuery({
    queryKey: ['workspaces', active.id, 'crm', 'deals'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/crm/deals', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  const pipeline = pipelines.data?.[0]

  async function createDeal(e: FormEvent) {
    e.preventDefault()
    if (!pipeline) return
    await api.POST('/workspaces/{workspaceId}/crm/deals', {
      params: { path: { workspaceId: active.id } },
      body: {
        pipeline_id: pipeline.id,
        title,
        stage_key: pipeline.stages[0]?.key ?? 'lead',
        amount_minor: Math.max(0, Math.round(Number(amount || 0) * 100)),
        currency,
      },
    })
    setTitle('')
    setAmount('0')
    await qc.invalidateQueries({ queryKey: ['workspaces', active.id, 'crm', 'deals'] })
  }

  if (pipelines.isPending || deals.isPending) return <LoadingState />

  return (
    <div className="flex flex-col gap-5">
      <Card title={t('crm.deals.addTitle')}>
        <form onSubmit={createDeal} className="grid gap-2 sm:grid-cols-[1fr_10rem_7rem_auto]">
          <TextField
            label={t('crm.deals.title')}
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            required
          />
          <TextField
            label={t('crm.deals.amount')}
            value={amount}
            onChange={(e) => setAmount(e.target.value)}
          />
          <NativeSelect
            label={t('crm.deals.currency')}
            value={currency}
            onChange={(e) => setCurrency(e.target.value)}
            options={[
              { value: 'USD', label: 'USD' },
              { value: 'BDT', label: 'BDT' },
            ]}
          />
          <div className="self-end">
            <Button type="submit" disabled={!title.trim()}>
              {t('crm.deals.create')}
            </Button>
          </div>
        </form>
      </Card>
      <div className="grid gap-3 md:grid-cols-5">
        {(pipeline?.stages ?? []).map((stage) => (
          <Card key={stage.key} title={stage.label}>
            <ul className="flex flex-col gap-2 text-sm">
              {(deals.data ?? [])
                .filter((d) => d.stage_key === stage.key)
                .map((d) => (
                  <li key={d.id} className="rounded-control border border-border p-2">
                    <p className="font-medium">{d.title}</p>
                    <p className="text-xs text-fg-muted tabular-nums">
                      {(d.amount_minor / 100).toLocaleString(i18n.language, {
                        style: 'currency',
                        currency: d.currency,
                      })}
                    </p>
                  </li>
                ))}
            </ul>
          </Card>
        ))}
      </div>
    </div>
  )
}

function CompaniesTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [name, setName] = useState('')
  const [domain, setDomain] = useState('')

  const companies = useQuery({
    queryKey: ['workspaces', active.id, 'crm', 'companies'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/crm/companies', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  async function create(e: FormEvent) {
    e.preventDefault()
    await api.POST('/workspaces/{workspaceId}/crm/companies', {
      params: { path: { workspaceId: active.id } },
      body: { name, domain: domain || null },
    })
    setName('')
    setDomain('')
    await qc.invalidateQueries({ queryKey: ['workspaces', active.id, 'crm', 'companies'] })
  }

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('crm.companies.addTitle')}>
        <form onSubmit={create} className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
          <TextField
            label={t('crm.companies.name')}
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
          />
          <TextField
            label={t('crm.companies.domain')}
            value={domain}
            onChange={(e) => setDomain(e.target.value)}
          />
          <div className="self-end">
            <Button type="submit" disabled={!name.trim()}>
              {t('crm.companies.create')}
            </Button>
          </div>
        </form>
      </Card>
      {companies.isPending ? (
        <LoadingState />
      ) : (companies.data ?? []).length === 0 ? (
        <p className="text-sm text-fg-muted">{t('crm.companies.none')}</p>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2">
          {companies.data?.map((co) => (
            <Card key={co.id} title={co.name}>
              <p className="text-xs text-fg-muted">
                {co.domain ?? '—'} · {co.contact_count ?? 0} contacts
              </p>
            </Card>
          ))}
        </ul>
      )}
    </div>
  )
}
