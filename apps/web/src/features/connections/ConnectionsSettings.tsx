import { useMutation, useQueryClient } from '@tanstack/react-query'
import { FlaskConical, Link2, Plug, RefreshCw } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { translateOr } from '../../i18n/dynamic.ts'
import { api, unwrap } from '../../lib/api.ts'
import { browser } from '../../lib/browser.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { CapabilityList } from './CapabilityList.tsx'
import {
  connectionKeys,
  useConnections,
  useProviders,
  type Connection,
  type Provider,
} from './connectionsApi.ts'

export function ConnectionsSettings() {
  const { t } = useTranslation()
  const { active, can, workspaces, setActive } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const providers = useProviders(active.id)
  const connections = useConnections(active.id)
  const manage = can('connection.manage')
  const [connecting, setConnecting] = useState<Provider | null>(null)
  const outcome = { connected: params.get('connected'), error: params.get('connection_error') }

  // The OAuth callback names the workspace it connected to; show that one.
  const returnedWorkspace = params.get('workspace')
  useEffect(() => {
    if (
      returnedWorkspace &&
      returnedWorkspace !== active.id &&
      workspaces.some((w) => w.id === returnedWorkspace)
    )
      setActive(returnedWorkspace)
  }, [returnedWorkspace, active.id, workspaces, setActive])

  const dismissOutcome = () => setParams({ tab: 'connections' }, { replace: true })

  return (
    <div className="flex flex-col gap-5">
      {outcome.connected && (
        <Notice
          tone="success"
          action={
            <Button size="sm" variant="ghost" onClick={dismissOutcome}>
              {t('common.dismiss')}
            </Button>
          }
        >
          {t('connections.outcome.connected')}
        </Notice>
      )}
      {outcome.error && (
        <Notice
          tone="warning"
          action={
            <Button size="sm" variant="ghost" onClick={dismissOutcome}>
              {t('common.dismiss')}
            </Button>
          }
        >
          {translateOr(
            `connections.outcome.errors.${outcome.error}`,
            t('connections.outcome.errors.failed'),
          )}
        </Notice>
      )}

      <Card title={t('connections.connected')}>
        {connections.isPending && <LoadingState />}
        {connections.isSuccess && connections.data.length === 0 && (
          <EmptyState
            headingLevel={3}
            icon={Plug}
            title={t('connections.emptyTitle')}
            body={t('connections.emptyBody')}
          />
        )}
        <div className="flex flex-col gap-4">
          {connections.data?.map((c) => (
            <ConnectionCard
              key={c.id}
              connection={c}
              manage={manage}
              onReconnect={(p) => setConnecting(p)}
              providers={providers.data ?? []}
            />
          ))}
        </div>
      </Card>

      <Card title={t('connections.available')}>
        <p className="mb-4 text-sm text-fg-muted">{t('connections.availableBody')}</p>
        {providers.isPending && <LoadingState rows={2} />}
        <ul className="grid gap-3 sm:grid-cols-2">
          {providers.data?.map((p) => (
            <li
              key={p.key}
              className="flex flex-col gap-2 rounded-control border border-border p-4"
            >
              <div className="flex items-center gap-2">
                {p.is_test ? (
                  <FlaskConical aria-hidden className="size-4 text-warning" />
                ) : (
                  <Link2 aria-hidden className="size-4 text-fg-muted" />
                )}
                <span className="font-medium text-fg">{p.name}</span>
                {p.is_test && (
                  <span className="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">
                    {t('connections.testBadge')}
                  </span>
                )}
              </div>
              <p className="text-sm text-fg-muted">
                {p.availability === 'available'
                  ? p.description
                  : (p.unavailable_reason ?? t('connections.unavailable'))}
              </p>
              <div>
                <Button
                  size="sm"
                  variant={p.availability === 'available' ? 'primary' : 'secondary'}
                  unavailableReason={
                    p.availability !== 'available'
                      ? (p.unavailable_reason ?? t('connections.unavailable'))
                      : !manage
                        ? t('connections.needsPermission')
                        : undefined
                  }
                  onClick={() => setConnecting(p)}
                >
                  {p.availability === 'available'
                    ? t('connections.connect')
                    : t('connections.notYetAvailable')}
                </Button>
              </div>
            </li>
          ))}
        </ul>
      </Card>

      <ConnectDialog provider={connecting} onOpenChange={(open) => !open && setConnecting(null)} />
    </div>
  )
}

function ConnectDialog({
  provider,
  onOpenChange,
}: {
  provider: Provider | null
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const { brands, active: activeBrand } = useActiveBrand()
  const [brandId, setBrandId] = useState<string>('')
  const start = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/integrations/{provider}/authorize', {
          params: { path: { workspaceId: active.id, provider: provider?.key ?? '' } },
          body: { brand_id: (brandId || activeBrand?.id) ?? null },
        }),
      ),
    onSuccess: (result) => browser.go(result.authorization_url),
  })

  return (
    <Dialog
      open={provider !== null}
      onOpenChange={(open) => {
        if (!open) start.reset()
        onOpenChange(open)
      }}
      title={t('connections.dialog.title', { name: provider?.name ?? '' })}
      description={t('connections.dialog.description')}
    >
      {provider && (
        <div className="flex flex-col gap-4">
          {provider.is_test && <Notice tone="warning">{t('connections.dialog.testNotice')}</Notice>}
          <div>
            <h3 className="mb-2 text-sm font-medium text-fg">
              {t('connections.dialog.permissions')}
            </h3>
            <ul className="flex flex-col gap-1.5 text-sm">
              {provider.scopes.map((s) => (
                <li key={s.scope}>
                  <code className="rounded bg-surface-muted px-1.5 py-0.5 text-xs">{s.scope}</code>{' '}
                  <span className="text-fg-muted">{s.reason}</span>
                </li>
              ))}
            </ul>
          </div>
          <NativeSelect
            label={t('connections.dialog.brand')}
            value={brandId || activeBrand?.id || ''}
            onChange={(e) => setBrandId(e.target.value)}
            options={[
              { value: '', label: t('connections.dialog.noBrand') },
              ...brands.map((b) => ({ value: b.id, label: b.name })),
            ]}
          />
          <FormAlert error={start.error} />
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={() => onOpenChange(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="primary"
              loading={start.isPending || start.isSuccess}
              onClick={() => start.mutate()}
            >
              {t('connections.dialog.continue', { name: provider.name })}
            </Button>
          </div>
        </div>
      )}
    </Dialog>
  )
}

function ConnectionCard({
  connection,
  manage,
  onReconnect,
  providers,
}: {
  connection: Connection
  manage: boolean
  onReconnect: (p: Provider) => void
  providers: Provider[]
}) {
  const { t, i18n } = useTranslation()
  const queryClient = useQueryClient()
  const { active } = useWorkspace()
  const { brands } = useActiveBrand()
  const [confirming, setConfirming] = useState(false)
  const path = { params: { path: { workspaceId: active.id, connectionId: connection.id } } }
  const refreshList = () =>
    queryClient.invalidateQueries({ queryKey: connectionKeys.list(active.id) })
  const refresh = useMutation({
    mutationFn: async () =>
      unwrap(await api.POST('/workspaces/{workspaceId}/connections/{connectionId}/refresh', path)),
    onSettled: refreshList,
  })
  const disconnect = useMutation({
    mutationFn: async () =>
      unwrap(await api.DELETE('/workspaces/{workspaceId}/connections/{connectionId}', path)),
    onSuccess: refreshList,
  })
  const assign = useMutation({
    mutationFn: async ({ accountId, brandId }: { accountId: string; brandId: string | null }) =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/social-accounts/{accountId}', {
          params: { path: { workspaceId: active.id, accountId } },
          body: { brand_id: brandId },
        }),
      ),
    onSuccess: refreshList,
  })
  const provider = providers.find((p) => p.key === connection.provider)
  const needsReauth = connection.status === 'needs_reauthorization'

  return (
    <section
      aria-label={connection.display_name}
      className="rounded-control border border-border p-4"
    >
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 className="font-medium text-fg">
            {connection.display_name}
            {connection.is_test && (
              <span className="ms-2 rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">
                {t('connections.testBadge')}
              </span>
            )}
          </h3>
          <p className="text-xs text-fg-muted">
            {t('connections.meta', {
              provider: connection.provider_name,
              name: connection.connected_by ?? '—',
              date: new Date(connection.connected_at).toLocaleDateString(i18n.language, {
                dateStyle: 'medium',
              }),
            })}
          </p>
        </div>
        {needsReauth ? (
          <StatusBadge tone="warning">{t('connections.status.needs_reauthorization')}</StatusBadge>
        ) : (
          <StatusBadge tone="success">{t('connections.status.active')}</StatusBadge>
        )}
      </div>
      {needsReauth && (
        <div className="mt-3">
          <Notice tone="warning">{t('connections.reauthNotice')}</Notice>
        </div>
      )}
      <FormAlert error={refresh.error ?? disconnect.error ?? assign.error} />

      <ul className="mt-4 flex flex-col gap-4">
        {connection.accounts.map((account) => (
          <li key={account.id} className="flex flex-col gap-3 border-t border-border pt-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
              <div>
                <div className="text-sm font-medium text-fg">{account.display_name}</div>
                <div className="text-xs text-fg-muted">
                  {account.username ? `@${account.username} · ` : ''}
                  {translateOr(
                    `connections.accountTypes.${account.account_type}`,
                    account.account_type,
                  )}
                </div>
              </div>
              <div className="w-56">
                <NativeSelect
                  label={t('connections.brandFor', { name: account.display_name })}
                  disabled={!manage}
                  value={account.brand_id ?? ''}
                  onChange={(e) =>
                    assign.mutate({ accountId: account.id, brandId: e.target.value || null })
                  }
                  options={[
                    { value: '', label: t('connections.dialog.noBrand') },
                    ...brands.map((b) => ({ value: b.id, label: b.name })),
                  ]}
                />
              </div>
            </div>
            <CapabilityList capabilities={account.capabilities} />
          </li>
        ))}
      </ul>

      {manage && (
        <div className="mt-4 flex flex-wrap gap-2 border-t border-border pt-4">
          {needsReauth && provider && (
            <Button size="sm" variant="primary" onClick={() => onReconnect(provider)}>
              {t('connections.reconnect')}
            </Button>
          )}
          {!needsReauth && (
            <Button
              size="sm"
              icon={<RefreshCw aria-hidden className="size-4" />}
              loading={refresh.isPending}
              onClick={() => refresh.mutate()}
            >
              {t('connections.recheck')}
            </Button>
          )}
          <Button
            size="sm"
            variant="ghost"
            className="text-danger"
            onClick={() => setConfirming(true)}
          >
            {t('connections.disconnect')}
          </Button>
        </div>
      )}

      <Dialog
        open={confirming}
        onOpenChange={setConfirming}
        title={t('connections.disconnectTitle', { name: connection.display_name })}
        description={t('connections.disconnectBody')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirming(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="danger"
              loading={disconnect.isPending}
              onClick={() =>
                disconnect.mutate(undefined, { onSuccess: () => setConfirming(false) })
              }
            >
              {t('connections.disconnect')}
            </Button>
          </>
        }
      />
    </section>
  )
}
