import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { aiKeys, useAiCredits, useAiProviders, type AiProvider } from './aiApi.ts'

/** Settings → AI: credits with the ledger, and the workspace's own provider keys. */
export function AiSettings() {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const credits = useAiCredits(active.id)
  const providers = useAiProviders(active.id, can('content.create') || can('connection.manage'))
  const manageKeys = can('connection.manage')
  const manageWorkspace = can('workspace.manage')
  const c = credits.data

  return (
    <div className="flex flex-col gap-5">
      <Card title={t('ai.settings.credits')}>
        {c && (
          <div className="flex flex-col gap-3">
            <p className="text-2xl font-semibold tabular">
              {t('ai.balance', { count: c.balance, allowance: c.monthly_allowance })}
            </p>
            <p className="text-sm text-fg-muted">
              {t('ai.settings.creditsNote', {
                value: c.credit_usd,
                date: new Date(c.resets_at).toLocaleDateString(i18n.language, {
                  dateStyle: 'medium',
                }),
              })}
            </p>
            {c.entries && c.entries.length > 0 && (
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <caption className="sr-only">{t('ai.settings.ledger')}</caption>
                  <thead className="text-start text-xs text-fg-muted">
                    <tr>
                      <th scope="col" className="py-1 text-start font-medium">
                        {t('ai.settings.when')}
                      </th>
                      <th scope="col" className="py-1 text-start font-medium">
                        {t('ai.settings.entry')}
                      </th>
                      <th scope="col" className="py-1 text-end font-medium">
                        {t('ai.settings.creditsCol')}
                      </th>
                      <th scope="col" className="py-1 text-end font-medium">
                        {t('ai.settings.balanceCol')}
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {c.entries.map((e) => (
                      <tr key={e.id}>
                        <td className="py-1.5 text-fg-muted tabular">
                          {new Date(e.created_at).toLocaleString(i18n.language, {
                            dateStyle: 'short',
                            timeStyle: 'short',
                          })}
                        </td>
                        <td className="py-1.5">
                          {t(`ai.ledger.${e.type}`)}
                          {e.provider && <span className="text-fg-muted"> · {e.provider}</span>}
                          {e.quantity && (
                            <span className="text-fg-muted">
                              {' '}
                              ·{' '}
                              {t('ai.settings.tokens', {
                                input: e.quantity.input_tokens ?? 0,
                                output: e.quantity.output_tokens ?? 0,
                              })}
                            </span>
                          )}
                        </td>
                        <td className="py-1.5 text-end tabular">
                          {e.credits > 0 ? `+${e.credits}` : e.credits}
                        </td>
                        <td className="py-1.5 text-end text-fg-muted tabular">{e.balance_after}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        )}
      </Card>

      <LowCreditAlertCard threshold={c?.low_credit_threshold ?? null} canManage={manageWorkspace} />

      <Card title={t('ai.settings.keys')}>
        <p className="mb-4 text-sm text-fg-muted">{t('ai.settings.keysNote')}</p>
        <ul className="flex flex-col divide-y divide-border">
          {providers.data
            ?.filter((p) => p.byok.supported)
            .map((p) => (
              <KeyRow key={p.key} provider={p} canManage={manageKeys} />
            ))}
        </ul>
      </Card>
    </div>
  )
}

function LowCreditAlertCard({
  threshold,
  canManage,
}: {
  threshold: number | null
  canManage: boolean
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const [value, setValue] = useState(threshold === null ? '' : String(threshold))
  const save = useMutation({
    mutationFn: async () => {
      const trimmed = value.trim()
      const parsed = trimmed === '' ? null : Number(trimmed)
      return unwrap(
        await api.PUT('/workspaces/{workspaceId}/ai/credits/alert', {
          params: { path: { workspaceId: active.id } },
          body: { low_credit_threshold: parsed },
        }),
      ).data
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: aiKeys.credits(active.id) })
      notify({ title: t('ai.settings.alertSaved'), tone: 'success' })
    },
  })

  return (
    <Card title={t('ai.settings.alertTitle')}>
      <form
        className="flex flex-wrap items-end gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="min-w-64 flex-1">
          <TextField
            label={t('ai.settings.alertLabel')}
            hint={t('ai.settings.alertHint')}
            type="number"
            min={1}
            max={1000000}
            value={value}
            disabled={!canManage}
            onChange={(e) => setValue(e.target.value)}
          />
        </div>
        {canManage && (
          <Button type="submit" variant="primary" loading={save.isPending}>
            {t('ai.settings.alertSave')}
          </Button>
        )}
      </form>
      <FormAlert error={save.error} />
    </Card>
  )
}

function KeyRow({ provider, canManage }: { provider: AiProvider; canManage: boolean }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  const [value, setValue] = useState('')
  const [editing, setEditing] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const path = { params: { path: { workspaceId: active.id, provider: provider.key } } }
  const action = useMutation({
    mutationFn: async (run: () => Promise<unknown>) => run(),
    onSuccess: () => {
      setValue('')
      setEditing(false)
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: aiKeys.providers(active.id) }),
  })
  const key = provider.byok.key
  const tone = key?.status === 'valid' ? 'success' : key?.status === 'invalid' ? 'danger' : 'info'
  const save = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(async () =>
      unwrap(
        await api.PUT('/workspaces/{workspaceId}/ai/keys/{provider}', {
          ...path,
          body: { api_key: value },
        }),
      ),
    )
  }

  return (
    <li className="flex flex-col gap-2 py-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-medium">{provider.name}</span>
        {key ? (
          <StatusBadge tone={tone}>
            {t(`ai.keyStatus.${key.status}`, { hint: key.hint })}
          </StatusBadge>
        ) : (
          <span className="text-sm text-fg-muted">{t('ai.settings.noKey')}</span>
        )}
      </div>
      {key?.last_error && <span className="text-xs text-danger">{key.last_error}</span>}
      {!provider.model && <span className="text-xs text-fg-muted">{t('ai.settings.noModel')}</span>}
      <FormAlert error={action.error} />
      {canManage && (editing || !key) ? (
        <form onSubmit={save} className="flex flex-wrap items-end gap-2">
          <div className="min-w-56 flex-1">
            <TextField
              label={t('ai.settings.keyLabel', { name: provider.name })}
              type="password"
              autoComplete="off"
              spellCheck={false}
              value={value}
              onChange={(e) => setValue(e.target.value)}
            />
          </div>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={value.trim().length < 10 ? t('ai.settings.keyRequired') : undefined}
            hintAlign="end"
          >
            {key ? t('ai.settings.replace') : t('ai.settings.save')}
          </Button>
          {editing && (
            <Button variant="ghost" onClick={() => setEditing(false)}>
              {t('common.cancel')}
            </Button>
          )}
        </form>
      ) : (
        canManage &&
        key && (
          <div className="flex flex-wrap gap-2">
            <Button
              size="sm"
              loading={action.isPending}
              onClick={() =>
                action.mutate(async () =>
                  unwrap(await api.POST('/workspaces/{workspaceId}/ai/keys/{provider}/test', path)),
                )
              }
            >
              {t('ai.settings.test')}
            </Button>
            <Button size="sm" onClick={() => setEditing(true)}>
              {t('ai.settings.replace')}
            </Button>
            {confirmDelete ? (
              <span
                role="group"
                aria-label={t('ai.settings.delete')}
                className="flex flex-wrap items-center gap-2 text-sm"
              >
                {t('ai.settings.confirmDelete', { name: provider.name })}
                <Button
                  size="sm"
                  variant="danger"
                  loading={action.isPending}
                  onClick={() =>
                    action.mutate(
                      async () =>
                        unwrap(
                          await api.DELETE('/workspaces/{workspaceId}/ai/keys/{provider}', path),
                        ),
                      { onSettled: () => setConfirmDelete(false) },
                    )
                  }
                >
                  {t('ai.settings.delete')}
                </Button>
                <Button size="sm" variant="ghost" onClick={() => setConfirmDelete(false)}>
                  {t('common.cancel')}
                </Button>
              </span>
            ) : (
              <Button size="sm" variant="ghost" onClick={() => setConfirmDelete(true)}>
                {t('ai.settings.delete')}
              </Button>
            )}
          </div>
        )
      )}
    </li>
  )
}
