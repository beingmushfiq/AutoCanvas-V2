import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Building2, Download, Sparkles, Users } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { SearchInput } from '../../components/ui/SearchInput.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { Toolbar } from '../../components/ui/Toolbar.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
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
      <div className="page-frame">
        <EmptyState icon={Users} title={t('crm.offTitle')} body={t('crm.offBody')} />
      </div>
    )
  }

  return (
    <div className="page-frame">
      <PageHeader
        title={t('nav.modules.crm.label')}
        description={t('crm.description')}
        actions={
          <Button asChild size="sm">
            <a href={`/api/v1/workspaces/${active.id}/crm/contacts/export`}>
              <Download aria-hidden className="size-4" />
              {t('crm.exportCsv')}
            </a>
          </Button>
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
  const { t, i18n } = useTranslation()
  const [adding, setAdding] = useState(false)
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
      setAdding(false)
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

  const lifecycle = (key: string) => t(`crm.lifecycle.${key}`, { defaultValue: key })

  return (
    <div className="grid overflow-hidden rounded-card border border-border bg-surface lg:min-h-[32rem] lg:grid-cols-[22rem_minmax(0,1fr)]">
      <div className="flex min-w-0 flex-col border-border lg:border-e">
        <div className="flex items-center gap-2 border-b border-border px-3 py-2.5">
          <SearchInput
            label={t('crm.contacts.search')}
            clearLabel={t('feed.clearSearch')}
            value={q}
            onCommit={setQ}
            className="sm:w-full"
          />
          <Button size="sm" variant="primary" onClick={() => setAdding(true)}>
            {t('crm.contacts.create')}
          </Button>
        </div>
        {contacts.isPending ? (
          <div className="p-3">
            <LoadingState rows={4} />
          </div>
        ) : contacts.isError ? (
          <ErrorState compact onRetry={() => void contacts.refetch()} />
        ) : (contacts.data ?? []).length === 0 ? (
          <EmptyState
            compact
            icon={Users}
            headingLevel={3}
            title={q ? t('crm.contacts.noMatch', { q }) : t('crm.contacts.none')}
          />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {contacts.data?.map((c) => (
              <li key={c.id}>
                <button
                  type="button"
                  aria-label={c.full_name}
                  aria-current={c.id === selectedId ? 'true' : undefined}
                  onClick={() => {
                    setSelectedId(c.id)
                    setBrief(null)
                  }}
                  className={cn(
                    'relative flex w-full items-center gap-3 px-4 py-3 text-start transition-colors hover:bg-surface-muted',
                    c.id === selectedId && 'bg-surface-muted',
                  )}
                >
                  {c.id === selectedId && (
                    <span
                      aria-hidden
                      className="absolute start-0 top-0 bottom-0 w-0.5 bg-accent-anchor"
                    />
                  )}
                  <span
                    aria-hidden
                    className="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-muted text-xs font-semibold text-fg-muted ring-1 ring-border"
                  >
                    {c.full_name
                      .split(/\s+/)
                      .slice(0, 2)
                      .map((p) => p.charAt(0).toUpperCase())
                      .join('')}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-[13px] font-medium text-fg">
                      {c.full_name}
                    </span>
                    <span className="block truncate text-xs text-fg-subtle">
                      {c.email ?? c.phone ?? c.source ?? ''}
                    </span>
                  </span>
                  <span className="flex shrink-0 flex-col items-end gap-0.5">
                    <span className="text-xs text-fg-muted">{lifecycle(c.lifecycle)}</span>
                    <span className="text-[11px] text-fg-subtle tabular">
                      {t('crm.contacts.score', { score: c.score })}
                    </span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>

      <div className="min-w-0">
        {!selectedId ? (
          <EmptyState
            compact
            icon={Users}
            title={t('crm.contacts.pickTitle')}
            body={t('crm.contacts.pickBody')}
          />
        ) : detail.isPending ? (
          <div className="p-5">
            <LoadingState rows={4} />
          </div>
        ) : detail.isError ? (
          <ErrorState compact onRetry={() => void detail.refetch()} />
        ) : detail.data ? (
          <div className="flex flex-col gap-5 p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div className="min-w-0">
                <h2 className="text-[15px] font-semibold text-fg">{detail.data.full_name}</h2>
                <p className="text-[13px] text-fg-muted">
                  {[detail.data.email, detail.data.phone].filter(Boolean).join(' · ') ||
                    t('crm.contacts.noDetails')}
                </p>
              </div>
              <Button
                size="sm"
                icon={<Sparkles aria-hidden className="size-4" />}
                onClick={() => void runBrief()}
              >
                {t('crm.contacts.aiBrief')}
              </Button>
            </div>
            {detail.data.identities.length > 0 && (
              <div className="flex flex-wrap gap-1.5">
                {detail.data.identities.map((id) => (
                  <span
                    key={id.id}
                    className="rounded-full border border-border px-2 py-0.5 text-xs text-fg-muted"
                  >
                    {t(`crm.channels.${id.channel}`, { defaultValue: id.channel })}
                  </span>
                ))}
              </div>
            )}
            {brief && (
              <div className="rounded-control border border-border bg-canvas p-3 text-[13px]">
                <p className="font-medium text-fg">{brief.next_action}</p>
                <p className="mt-1 text-fg-muted">{brief.summary}</p>
                <p className="mt-2 text-xs text-fg-subtle">{t('crm.contacts.piiRedacted')}</p>
              </div>
            )}
            <section aria-labelledby="crm-timeline">
              <h3 id="crm-timeline" className="mb-2 text-[13px] font-semibold text-fg">
                {t('crm.contacts.timeline')}
              </h3>
              <form onSubmit={addNote} className="mb-2 flex gap-2">
                <input
                  aria-label={t('crm.contacts.addNote')}
                  placeholder={t('crm.contacts.addNote')}
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  className="h-8 min-w-0 flex-1 rounded-control border border-border-strong bg-surface px-2.5 text-[13px] placeholder:text-fg-subtle"
                />
                <Button size="sm" type="submit" disabled={!note.trim()}>
                  {t('crm.contacts.log')}
                </Button>
              </form>
              <ol className="flex flex-col divide-y divide-border">
                {detail.data.timeline.map((ev) => (
                  <li
                    key={ev.id}
                    className="flex items-start justify-between gap-4 py-2.5 text-[13px]"
                  >
                    <span className="min-w-0">
                      <span className="block text-fg">{ev.summary}</span>
                      <span className="block text-xs text-fg-subtle">
                        {t(`crm.eventTypes.${ev.type}`, { defaultValue: ev.type })}
                      </span>
                    </span>
                    <time
                      className="shrink-0 text-xs text-fg-subtle tabular"
                      dateTime={ev.occurred_at}
                    >
                      {new Date(ev.occurred_at).toLocaleDateString(i18n.language, {
                        month: 'short',
                        day: 'numeric',
                      })}
                    </time>
                  </li>
                ))}
              </ol>
            </section>
          </div>
        ) : null}
      </div>

      <Dialog open={adding} onOpenChange={setAdding} title={t('crm.contacts.addTitle')}>
        <form onSubmit={createContact} className="flex flex-col gap-3">
          <FormAlert error={error} />
          <TextField
            label={t('crm.contacts.name')}
            value={fullName}
            onChange={(e) => setFullName(e.target.value)}
            required
          />
          <div className="grid gap-3 sm:grid-cols-2">
            <TextField
              label={t('crm.contacts.email')}
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
            <TextField
              label={t('crm.contacts.phone')}
              type="tel"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
            />
          </div>
          <div className="flex justify-end gap-2 pt-1">
            <Button size="sm" variant="ghost" onClick={() => setAdding(false)}>
              {t('common.cancel')}
            </Button>
            <Button size="sm" type="submit" variant="primary" disabled={!fullName.trim()}>
              {t('crm.contacts.create')}
            </Button>
          </div>
        </form>
      </Dialog>
    </div>
  )
}

function DealsTab() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [title, setTitle] = useState('')
  const [amount, setAmount] = useState('')
  const [currency, setCurrency] = useState(active.currency === 'BDT' ? 'BDT' : 'USD')
  const [adding, setAdding] = useState(false)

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
    setAmount('')
    setAdding(false)
    await qc.invalidateQueries({ queryKey: ['workspaces', active.id, 'crm', 'deals'] })
  }

  if (pipelines.isPending || deals.isPending) return <LoadingState rows={4} />
  if (pipelines.isError || deals.isError)
    return (
      <ErrorState
        compact
        onRetry={() => {
          void pipelines.refetch()
          void deals.refetch()
        }}
      />
    )
  const money = (minor: number, code: string) =>
    (minor / 100).toLocaleString(i18n.language, {
      style: 'currency',
      currency: code,
      currencyDisplay: 'narrowSymbol',
      maximumFractionDigits: 0,
    })

  return (
    <div className="flex flex-col gap-4">
      <Toolbar
        label={t('crm.tabs.deals')}
        end={
          <Button size="sm" variant="primary" onClick={() => setAdding(true)}>
            {t('crm.deals.create')}
          </Button>
        }
      >
        <span className="text-[13px] text-fg-muted">{pipeline?.name}</span>
      </Toolbar>
      <div className="grid gap-3 overflow-x-auto md:grid-cols-5">
        {(pipeline?.stages ?? []).map((stage) => {
          const inStage = (deals.data ?? []).filter((d) => d.stage_key === stage.key)
          const total = inStage.reduce((sum, d) => sum + d.amount_minor, 0)
          return (
            <section
              key={stage.key}
              aria-label={stage.label}
              className="flex min-w-44 flex-col gap-2 rounded-card border border-border bg-canvas p-2"
            >
              <header className="flex items-baseline justify-between gap-2 px-1 pt-0.5">
                <h3 className="text-[13px] font-semibold text-fg">
                  {stage.label}{' '}
                  <span className="font-normal text-fg-subtle tabular">{inStage.length}</span>
                </h3>
                {total > 0 && (
                  <span className="text-xs text-fg-subtle tabular">
                    {money(total, inStage[0]?.currency ?? currency)}
                  </span>
                )}
              </header>
              <ul className="flex flex-col gap-1.5">
                {inStage.map((d) => (
                  <li key={d.id} className="rounded-control border border-border bg-surface p-2.5">
                    <p className="text-[13px] leading-5 font-medium text-fg">{d.title}</p>
                    <p className="mt-0.5 text-xs text-fg-muted tabular">
                      {money(d.amount_minor, d.currency)}
                    </p>
                  </li>
                ))}
              </ul>
            </section>
          )
        })}
      </div>

      <Dialog open={adding} onOpenChange={setAdding} title={t('crm.deals.addTitle')}>
        <form onSubmit={createDeal} className="flex flex-col gap-3">
          <TextField
            label={t('crm.deals.title')}
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            required
          />
          <div className="grid grid-cols-[1fr_8rem] gap-3">
            <TextField
              label={t('crm.deals.amount')}
              inputMode="decimal"
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
            />
            <NativeSelect
              label={t('crm.deals.currency')}
              value={currency}
              onChange={(e) => setCurrency(e.target.value)}
              options={[
                { value: 'BDT', label: 'BDT' },
                { value: 'USD', label: 'USD' },
              ]}
            />
          </div>
          <div className="flex justify-end gap-2 pt-1">
            <Button size="sm" variant="ghost" onClick={() => setAdding(false)}>
              {t('common.cancel')}
            </Button>
            <Button size="sm" type="submit" variant="primary" disabled={!title.trim()}>
              {t('crm.deals.create')}
            </Button>
          </div>
        </form>
      </Dialog>
    </div>
  )
}

function CompaniesTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [name, setName] = useState('')
  const [domain, setDomain] = useState('')
  const [adding, setAdding] = useState(false)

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
    setAdding(false)
    await qc.invalidateQueries({ queryKey: ['workspaces', active.id, 'crm', 'companies'] })
  }

  return (
    <div className="flex flex-col gap-4">
      <Toolbar
        label={t('crm.tabs.companies')}
        end={
          <Button size="sm" variant="primary" onClick={() => setAdding(true)}>
            {t('crm.companies.create')}
          </Button>
        }
      />
      {companies.isPending ? (
        <LoadingState rows={3} />
      ) : (companies.data ?? []).length === 0 ? (
        <EmptyState compact icon={Building2} headingLevel={3} title={t('crm.companies.none')} />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-card border border-border bg-surface">
          {companies.data?.map((co) => (
            <li
              key={co.id}
              className="flex items-center justify-between gap-4 px-4 py-3 text-[13px]"
            >
              <span className="min-w-0">
                <span className="block truncate font-medium text-fg">{co.name}</span>
                {co.domain && (
                  <span className="block truncate text-xs text-fg-subtle">{co.domain}</span>
                )}
              </span>
              <span className="shrink-0 text-xs text-fg-muted tabular">
                {t('crm.companies.contacts', { count: co.contact_count ?? 0 })}
              </span>
            </li>
          ))}
        </ul>
      )}

      <Dialog open={adding} onOpenChange={setAdding} title={t('crm.companies.addTitle')}>
        <form onSubmit={create} className="flex flex-col gap-3">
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
          <div className="flex justify-end gap-2 pt-1">
            <Button size="sm" variant="ghost" onClick={() => setAdding(false)}>
              {t('common.cancel')}
            </Button>
            <Button size="sm" type="submit" variant="primary" disabled={!name.trim()}>
              {t('crm.companies.create')}
            </Button>
          </div>
        </form>
      </Dialog>
    </div>
  )
}
