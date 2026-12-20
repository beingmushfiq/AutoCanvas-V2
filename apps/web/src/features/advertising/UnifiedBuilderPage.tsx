import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Megaphone } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

function briefTone(status: string): 'success' | 'warning' | 'danger' | 'info' {
  switch (status) {
    case 'published':
      return 'success'
    case 'partial':
      return 'warning'
    case 'failed':
      return 'danger'
    default:
      return 'info'
  }
}

/**
 * Unified Campaign Builder (/advertising/builder).
 * Shared brief -> independent native provider campaigns -> partial-safe launch.
 */
export function UnifiedBuilderPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('advertising.builder.title'))
  const { active } = useWorkspace()
  const qc = useQueryClient()

  const [name, setName] = useState('')
  const [objective, setObjective] = useState('LEAD_GENERATION')
  const [landingUrl, setLandingUrl] = useState('')
  const [selectedAccounts, setSelectedAccounts] = useState<string[]>([])
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const accountsQuery = useQuery({
    queryKey: ['advertising', active.id, 'accounts'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/accounts', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  const briefsQuery = useQuery({
    queryKey: ['advertising', active.id, 'briefs'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/briefs', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  if (!active.features.includes('advertising')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState
          icon={Megaphone}
          title={t('advertising.offTitle')}
          body={t('advertising.offBody')}
        />
      </div>
    )
  }

  function toggleAccount(id: string) {
    setSelectedAccounts((prev) =>
      prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id],
    )
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    if (!name.trim() || selectedAccounts.length === 0) return
    setError(null)
    setBusy(true)
    try {
      const accounts = accountsQuery.data ?? []
      const targets = selectedAccounts.map((id) => {
        const acct = accounts.find((a) => a.id === id)
        const provider = acct?.provider ?? 'meta'
        const campaignType =
          provider === 'meta'
            ? 'META_AUCTION'
            : provider === 'tiktok'
              ? 'SMART_PLUS'
              : provider === 'linkedin'
                ? 'SPONSORED_UPDATES'
                : 'SEARCH'
        return {
          account_id: id,
          campaign_type: campaignType,
          objective,
        }
      })
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/briefs', {
          params: { path: { workspaceId: active.id } },
          body: {
            name: name.trim(),
            objective,
            landing_page_url: landingUrl.trim() || null,
            targets,
          },
        }),
      )
      setName('')
      setLandingUrl('')
      setSelectedAccounts([])
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'briefs'] })
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  async function launchBrief(briefId: string) {
    setError(null)
    setBusy(true)
    try {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/briefs/{briefId}/launch', {
          params: { path: { workspaceId: active.id, briefId } },
          body: { confirm_launch: true },
        }),
      )
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'briefs'] })
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <div className="mb-3">
        <Link
          to="/advertising"
          className="inline-flex items-center gap-1.5 text-sm font-medium text-fg-muted hover:text-fg"
        >
          <ArrowLeft aria-hidden className="size-4" />
          {t('advertising.workspace.back')}
        </Link>
      </div>
      <PageHeader
        title={t('advertising.builder.title')}
        description={t('advertising.builder.description')}
      />
      <div className="mb-4">
        <Notice tone="info">{t('advertising.builder.notice')}</Notice>
      </div>
      {error ? (
        <div className="mb-4">
          <FormAlert error={error} />
        </div>
      ) : null}

      <div className="grid gap-6 lg:grid-cols-3">
        <Card className="p-5 lg:col-span-1">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.builder.formTitle')}</h2>
          <form onSubmit={(e) => void onSubmit(e)} className="flex flex-col gap-3">
            <TextField
              label={t('advertising.builder.name')}
              value={name}
              onChange={(e) => setName(e.target.value)}
              required
            />
            <NativeSelect
              label={t('advertising.workspace.objective')}
              value={objective}
              onChange={(e) => setObjective(e.target.value)}
              options={[
                { value: 'LEAD_GENERATION', label: 'LEAD_GENERATION' },
                { value: 'SALES', label: 'SALES' },
                { value: 'TRAFFIC', label: 'TRAFFIC' },
                { value: 'AWARENESS', label: 'AWARENESS' },
              ]}
            />
            <TextField
              label={t('advertising.builder.landingUrl')}
              value={landingUrl}
              placeholder="https://example.com"
              onChange={(e) => setLandingUrl(e.target.value)}
            />
            <fieldset className="flex flex-col gap-2">
              <legend className="mb-1 text-sm font-medium">
                {t('advertising.builder.targets')}
              </legend>
              {(accountsQuery.data ?? []).length === 0 ? (
                <p className="text-xs text-fg-muted">{t('advertising.workspace.noAccount')}</p>
              ) : (
                (accountsQuery.data ?? []).map((acct) => (
                  <label key={acct.id} className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={selectedAccounts.includes(acct.id)}
                      onChange={() => toggleAccount(acct.id)}
                    />
                    <span>
                      {acct.name} ({acct.provider.toUpperCase()} · {acct.currency})
                    </span>
                  </label>
                ))
              )}
            </fieldset>
            <Button type="submit" disabled={busy || selectedAccounts.length === 0}>
              {t('advertising.builder.create')}
            </Button>
          </form>
        </Card>

        <Card className="p-5 lg:col-span-2">
          <h2 className="mb-3 text-base font-semibold">{t('advertising.builder.listTitle')}</h2>
          {briefsQuery.isPending ? (
            <LoadingState />
          ) : briefsQuery.isError ? (
            <FormAlert error={briefsQuery.error} />
          ) : briefsQuery.data.length === 0 ? (
            <EmptyState
              icon={Megaphone}
              title={t('advertising.builder.emptyTitle')}
              body={t('advertising.builder.emptyBody')}
            />
          ) : (
            <ul className="divide-y divide-border">
              {briefsQuery.data.map((brief) => (
                <li key={brief.id} className="flex flex-col gap-2 py-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <div className="text-sm font-semibold">{brief.name}</div>
                      <div className="text-xs text-fg-muted">{brief.objective}</div>
                    </div>
                    <div className="flex items-center gap-2">
                      <StatusBadge tone={briefTone(brief.overall_status)}>
                        {brief.overall_status}
                      </StatusBadge>
                      <Button disabled={busy} onClick={() => void launchBrief(brief.id)}>
                        {t('advertising.builder.launch')}
                      </Button>
                    </div>
                  </div>
                  {brief.compatibility_warnings && brief.compatibility_warnings.length > 0 ? (
                    <ul className="list-disc space-y-0.5 pl-5 text-xs text-warning">
                      {brief.compatibility_warnings.map((w) => (
                        <li key={w}>{w}</li>
                      ))}
                    </ul>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </div>
  )
}
