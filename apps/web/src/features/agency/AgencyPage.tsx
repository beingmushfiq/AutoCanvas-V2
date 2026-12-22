import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { Building2, Check, Copy } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useMediaList } from '../media/mediaApi.ts'
import { workspacesQueryKey, useWorkspace } from '../workspaces/workspaceStore.ts'

type Client = components['schemas']['ClientWorkspace']
type Limits = components['schemas']['ClientLimits']
type WhiteLabel = components['responses']['WhiteLabel']['content']['application/json']['data']

const LIMIT_KEYS = ['seats', 'brands', 'social_accounts', 'monthly_ai_credits'] as const

/** Client workspaces and white-label branding for agencies (BILLING.md §8). */
export function AgencyPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('agency.title'))
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === 'white-label' ? 'white-label' : 'clients'

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader title={t('agency.title')} description={t('agency.description')} />
      <Tabs
        label={t('agency.title')}
        value={tab}
        onValueChange={(v) => setParams(v === 'clients' ? {} : { tab: v }, { replace: true })}
        tabs={[
          {
            value: 'clients',
            label: t('agency.tabs.clients'),
            content: tab === 'clients' ? <Clients /> : null,
          },
          {
            value: 'white-label',
            label: t('agency.tabs.whiteLabel'),
            content: tab === 'white-label' ? <WhiteLabelSettings /> : null,
          },
        ]}
      />
    </div>
  )
}

function Clients() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const [editing, setEditing] = useState<Client | 'new' | null>(null)
  const [releasing, setReleasing] = useState<Client | null>(null)
  const clients = useQuery({
    queryKey: ['workspaces', active.id, 'clients'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/clients', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  const release = useMutation({
    mutationFn: async (c: Client) =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/clients/{clientId}/release', {
          params: { path: { workspaceId: active.id, clientId: c.id } },
        }),
      ),
    onSuccess: async () => {
      setReleasing(null)
      await queryClient.invalidateQueries({ queryKey: ['workspaces', active.id, 'clients'] })
      await queryClient.invalidateQueries({ queryKey: workspacesQueryKey, exact: true })
    },
  })

  if (active.agency) return <Notice>{t('agency.managedBy', { name: active.agency.name })}</Notice>
  if (active.type === 'personal')
    return (
      <EmptyState
        icon={Building2}
        title={t('agency.personalTitle')}
        body={t('agency.personalBody')}
      />
    )
  if (clients.isPending) return <LoadingState />
  if (!clients.data) return <FormAlert error={clients.error} />
  const data = clients.data
  const n = (v: number) => v.toLocaleString(i18n.language)

  if (data.allowed === 0) {
    return (
      <EmptyState
        icon={Building2}
        title={t('agency.notIncludedTitle')}
        body={t('agency.notIncludedBody')}
        action={
          <Button asChild variant="primary">
            <Link to="/billing?tab=plans">{t('agency.seePlans')}</Link>
          </Button>
        }
      />
    )
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-fg-muted">
          {t('agency.allowance', {
            used: data.clients.length,
            allowed: data.allowed,
            allotted: n(data.ai_credits.allotted),
            limit: n(data.ai_credits.limit),
          })}
        </p>
        <Button
          variant="primary"
          unavailableReason={data.clients.length >= data.allowed ? t('agency.atLimit') : undefined}
          onClick={() => setEditing('new')}
        >
          {t('agency.newClient')}
        </Button>
      </div>
      {data.clients.length === 0 && (
        <EmptyState icon={Building2} title={t('agency.emptyTitle')} body={t('agency.emptyBody')} />
      )}
      <ul className="grid gap-3 md:grid-cols-2">
        {data.clients.map((c) => (
          <li key={c.id}>
            <section
              aria-labelledby={`client-${c.id}`}
              className="flex h-full flex-col gap-3 rounded-card border border-border bg-surface p-4"
            >
              <h2 id={`client-${c.id}`} className="font-medium">
                {c.name}
              </h2>
              <dl className="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm">
                {LIMIT_KEYS.map((k) => (
                  <div key={k} className="contents">
                    <dt className="text-fg-muted">{t(`agency.limits.${k}`)}</dt>
                    <dd className="text-end tabular-nums">
                      {t('agency.usedOf', {
                        used: n(c.usage[k]?.used ?? 0),
                        limit: n(c.usage[k]?.limit ?? 0),
                      })}
                    </dd>
                  </div>
                ))}
              </dl>
              <div className="mt-auto flex flex-wrap gap-2">
                <Button size="sm" onClick={() => setEditing(c)}>
                  {t('agency.editLimits')}
                </Button>
                <Button size="sm" variant="ghost" onClick={() => setReleasing(c)}>
                  {t('agency.release')}
                </Button>
              </div>
            </section>
          </li>
        ))}
      </ul>

      {editing !== null && (
        <ClientDialog
          client={editing === 'new' ? null : editing}
          caps={data.caps}
          onClose={() => setEditing(null)}
        />
      )}
      <Dialog
        open={releasing !== null}
        onOpenChange={(o) => !o && setReleasing(null)}
        title={t('agency.releaseTitle', { name: releasing?.name ?? '' })}
        description={t('agency.releaseBody')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setReleasing(null)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="danger"
              loading={release.isPending}
              onClick={() => releasing && release.mutate(releasing)}
            >
              {t('agency.release')}
            </Button>
          </>
        }
      >
        <FormAlert error={release.error} />
      </Dialog>
    </div>
  )
}

function ClientDialog({
  client,
  caps,
  onClose,
}: {
  client: Client | null
  caps: Record<string, number>
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const [name, setName] = useState('')
  const [limits, setLimits] = useState<Limits>(() =>
    client
      ? {
          seats: client.usage.seats?.limit ?? 1,
          brands: client.usage.brands?.limit ?? 0,
          social_accounts: client.usage.social_accounts?.limit ?? 0,
          monthly_ai_credits: client.usage.monthly_ai_credits?.limit ?? 0,
        }
      : { seats: 3, brands: 2, social_accounts: 5, monthly_ai_credits: 5000 },
  )
  const save = useMutation({
    mutationFn: async () =>
      client
        ? unwrap(
            await api.PATCH('/workspaces/{workspaceId}/clients/{clientId}', {
              params: { path: { workspaceId: active.id, clientId: client.id } },
              body: { limits },
            }),
          )
        : unwrap(
            await api.POST('/workspaces/{workspaceId}/clients', {
              params: { path: { workspaceId: active.id } },
              body: { name, limits },
            }),
          ),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['workspaces', active.id, 'clients'] })
      await queryClient.invalidateQueries({ queryKey: workspacesQueryKey, exact: true })
      onClose()
    },
  })
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    save.mutate()
  }

  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={client ? t('agency.editTitle', { name: client.name }) : t('agency.newClient')}
      description={t('agency.limitsNote')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        {!client && (
          <TextField
            label={t('agency.clientName')}
            value={name}
            maxLength={120}
            onChange={(e) => setName(e.target.value)}
            error={errors.name?.[0]}
          />
        )}
        <div className="grid gap-3 sm:grid-cols-2">
          {LIMIT_KEYS.map((k) => (
            <TextField
              key={k}
              type="number"
              min={k === 'seats' ? 1 : 0}
              max={caps[k]}
              label={t(`agency.limits.${k}`)}
              hint={
                caps[k] !== undefined
                  ? t('agency.upTo', { cap: caps[k].toLocaleString() })
                  : undefined
              }
              value={String(limits[k])}
              error={errors[`limits.${k}`]?.[0]}
              onChange={(e) => setLimits((l) => ({ ...l, [k]: Number(e.target.value) }))}
            />
          ))}
        </div>
        {Object.keys(errors).length === 0 && <FormAlert error={save.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            variant="primary"
            type="submit"
            loading={save.isPending}
            unavailableReason={!client && name.trim() === '' ? t('agency.nameFirst') : undefined}
          >
            {client ? t('agency.saveLimits') : t('agency.create')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function WhiteLabelSettings() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const key = ['workspaces', active.id, 'white-label']
  const settings = useQuery({
    queryKey: key,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/white-label', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  if (settings.isPending) return <LoadingState />
  if (!settings.data) return <FormAlert error={settings.error} />
  if (!settings.data.entitled) {
    return (
      <EmptyState
        icon={Building2}
        title={t('agency.wl.notIncludedTitle')}
        body={t('agency.wl.notIncludedBody')}
        action={
          <Button asChild variant="primary">
            <Link to="/billing?tab=plans">{t('agency.seePlans')}</Link>
          </Button>
        }
      />
    )
  }
  const refresh = async (data: WhiteLabel) => {
    queryClient.setQueryData(key, data)
    await queryClient.invalidateQueries({ queryKey: workspacesQueryKey, exact: true })
  }

  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <BrandingForm initial={settings.data} onSaved={refresh} />
      <DomainCard settings={settings.data} onSaved={refresh} />
    </div>
  )
}

function BrandingForm({
  initial,
  onSaved,
}: {
  initial: WhiteLabel
  onSaved: (d: WhiteLabel) => Promise<void>
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const media = useMediaList(active.id, null)
  const [brandName, setBrandName] = useState(initial.brand_name ?? '')
  const [accent, setAccent] = useState(initial.accent_color ?? '#b45309')
  const [email, setEmail] = useState(initial.support_email ?? '')
  const [logo, setLogo] = useState(initial.logo?.id ?? '')
  const save = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.PUT('/workspaces/{workspaceId}/white-label', {
          params: { path: { workspaceId: active.id } },
          body: {
            brand_name: brandName.trim() || null,
            accent_color: accent,
            support_email: email.trim() || null,
            logo_asset_id: logo || null,
          },
        }),
      ).data,
    onSuccess: onSaved,
  })
  const errors = save.error instanceof ApiError ? save.error.fieldErrors : {}
  const images = (media.data?.pages.flatMap((p) => p.data) ?? []).filter(
    (a) => a.status === 'ready' && (a.mime_type ?? '').startsWith('image/'),
  )
  const valid = /^#[0-9a-fA-F]{6}$/.test(accent)

  return (
    <Card title={t('agency.wl.branding')}>
      <form
        className="flex flex-col gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <p className="text-sm text-fg-muted">{t('agency.wl.brandingNote')}</p>
        <TextField
          label={t('agency.wl.brandName')}
          value={brandName}
          maxLength={80}
          onChange={(e) => setBrandName(e.target.value)}
          error={errors.brand_name?.[0]}
        />
        <NativeSelect
          label={t('agency.wl.logo')}
          value={logo}
          onChange={(e) => setLogo(e.target.value)}
          options={[
            { value: '', label: t('agency.wl.noLogo') },
            ...images.map((a) => ({ value: a.id, label: a.filename })),
          ]}
        />
        <div className="flex items-start gap-3">
          <div className="flex-1">
            <TextField
              label={t('agency.wl.accent')}
              hint={t('agency.wl.accentHint')}
              value={accent}
              onChange={(e) => setAccent(e.target.value)}
              error={errors.accent_color?.[0]}
            />
          </div>
          <input
            type="color"
            aria-label={t('agency.wl.pickColour')}
            value={valid ? accent : '#b45309'}
            onChange={(e) => setAccent(e.target.value)}
            className="mt-[1.625rem] h-10 shrink-0 w-12 cursor-pointer rounded-control border border-border bg-surface"
          />
        </div>
        {valid && (
          <div className="flex items-center gap-2 text-sm">
            <span
              className="rounded-control px-3 py-1.5 font-medium text-white"
              style={{ backgroundColor: accent }}
            >
              {t('agency.wl.preview')}
            </span>
          </div>
        )}
        <TextField
          label={t('agency.wl.supportEmail')}
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          error={errors.support_email?.[0]}
        />
        <FormAlert error={Object.keys(errors).length > 0 ? undefined : save.error} />
        {save.isSuccess && <Notice tone="success">{t('agency.wl.saved')}</Notice>}
        <div>
          <Button type="submit" variant="primary" loading={save.isPending}>
            {t('agency.wl.save')}
          </Button>
        </div>
      </form>
    </Card>
  )
}

function DomainCard({
  settings,
  onSaved,
}: {
  settings: WhiteLabel
  onSaved: (d: WhiteLabel) => Promise<void>
}) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [domain, setDomain] = useState('')
  const path = { params: { path: { workspaceId: active.id } } }
  const action = useMutation({
    mutationFn: async (run: () => Promise<WhiteLabel>) => run(),
    onSuccess: onSaved,
  })
  const d = settings.domain
  const tone = d?.status === 'verified' ? 'success' : d?.status === 'failed' ? 'danger' : 'pending'

  return (
    <Card title={t('agency.wl.domain')}>
      <div className="flex flex-col gap-3">
        <p className="text-sm text-fg-muted">{t('agency.wl.domainNote')}</p>
        {!d ? (
          <form
            className="flex items-start gap-2"
            onSubmit={(e) => {
              e.preventDefault()
              action.mutate(
                async () =>
                  unwrap(
                    await api.PUT('/workspaces/{workspaceId}/white-label/domain', {
                      ...path,
                      body: { domain },
                    }),
                  ).data,
              )
            }}
          >
            <div className="flex-1">
              <TextField
                label={t('agency.wl.domainLabel')}
                placeholder="app.youragency.com"
                value={domain}
                onChange={(e) => setDomain(e.target.value)}
              />
            </div>
            <Button
              type="submit"
              className="mt-[1.625rem] shrink-0"
              loading={action.isPending}
              unavailableReason={domain.trim() === '' ? t('agency.wl.enterDomain') : undefined}
            >
              {t('agency.wl.addDomain')}
            </Button>
          </form>
        ) : (
          <>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="font-medium">{d.name}</span>
              <StatusBadge tone={tone}>{t(`agency.wl.status.${d.status}`)}</StatusBadge>
            </div>
            {d.status !== 'verified' && (
              <div className="flex flex-col gap-2 rounded-control bg-surface-muted p-3 text-sm">
                <p>{t('agency.wl.addRecord')}</p>
                <Record label={t('agency.wl.recordType')} value="TXT" copy={false} />
                <Record label={t('agency.wl.recordName')} value={d.record_name} />
                <Record label={t('agency.wl.recordValue')} value={d.record_value} />
              </div>
            )}
            {d.error && <p className="text-sm text-danger">{d.error}</p>}
            {d.verified_at && (
              <p className="text-sm text-fg-muted">
                {t('agency.wl.verifiedAt', {
                  date: new Date(d.verified_at).toLocaleString(i18n.language),
                })}
              </p>
            )}
            {d.status === 'verified' && (
              <p className="text-xs text-fg-muted">{t('agency.wl.servingNote')}</p>
            )}
            <div className="flex flex-wrap gap-2">
              {d.status !== 'verified' && (
                <Button
                  variant="primary"
                  loading={action.isPending}
                  onClick={() =>
                    action.mutate(
                      async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/white-label/domain/verify',
                            path,
                          ),
                        ).data,
                    )
                  }
                >
                  {t('agency.wl.verify')}
                </Button>
              )}
              <Button
                variant="ghost"
                onClick={() =>
                  action.mutate(
                    async () =>
                      unwrap(await api.DELETE('/workspaces/{workspaceId}/white-label/domain', path))
                        .data,
                  )
                }
              >
                {t('agency.wl.removeDomain')}
              </Button>
            </div>
          </>
        )}
        <FormAlert error={action.error} />
      </div>
    </Card>
  )
}

function Record({ label, value, copy = true }: { label: string; value: string; copy?: boolean }) {
  const { t } = useTranslation()
  const [copied, setCopied] = useState(false)
  return (
    <div className="flex items-start gap-2">
      <span className="w-12 shrink-0 pt-1 text-xs text-fg-muted">{label}</span>
      <code className="min-w-0 flex-1 rounded bg-surface px-2 py-1 font-mono text-xs break-all">
        {value}
      </code>
      {copy && (
        <IconButton
          size="sm"
          label={copied ? t('agency.wl.copied') : t('agency.wl.copy', { label })}
          icon={
            copied ? (
              <Check aria-hidden className="size-4" />
            ) : (
              <Copy aria-hidden className="size-4" />
            )
          }
          onClick={() => {
            void navigator.clipboard?.writeText(value).then(() => setCopied(true))
          }}
        />
      )}
    </div>
  )
}
