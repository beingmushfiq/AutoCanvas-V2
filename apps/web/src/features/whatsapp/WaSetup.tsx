import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useWaAction, type WaNumber } from './waApi.ts'

/** Numbers: connect a Cloud API number, or a simulated one for local use; simulate customer messages. */
export function WaSetup({ numbers }: { numbers: WaNumber[] }) {
  const { t, i18n } = useTranslation()
  const { can } = useWorkspace()
  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <Card title={t('wa.setup.numbers')}>
        {numbers.length === 0 ? (
          <p className="text-sm text-fg-muted">{t('wa.setup.none')}</p>
        ) : (
          <ul className="flex flex-col gap-3">
            {numbers.map((n) => (
              <li key={n.id} className="flex flex-col gap-1 text-sm">
                <span className="flex items-center justify-between gap-2">
                  <span className="font-medium">{n.display_number}</span>
                  <StatusBadge
                    tone={
                      n.quality_rating === 'GREEN'
                        ? 'success'
                        : n.quality_rating === 'RED'
                          ? 'danger'
                          : 'warning'
                    }
                  >
                    {t('wa.setup.quality', { rating: n.quality_rating })}
                  </StatusBadge>
                </span>
                <span className="text-xs text-fg-muted">
                  {n.verified_name ?? n.account.name} ·{' '}
                  {n.account.simulated ? t('wa.setup.simulated') : 'Cloud API'} ·{' '}
                  {n.daily_limit === null
                    ? t('wa.setup.noLimit')
                    : t('wa.setup.limit', {
                        count: n.daily_limit,
                        formatted: n.daily_limit.toLocaleString(i18n.language),
                      })}
                </span>
              </li>
            ))}
          </ul>
        )}
      </Card>
      {can('connection.manage') && <Connect />}
      {can('whatsapp.manage') && numbers.some((n) => n.account.simulated) && (
        <Simulate numbers={numbers.filter((n) => n.account.simulated)} />
      )}
    </div>
  )
}

function Connect() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useWaAction(active.id)
  const [f, setF] = useState({
    provider: 'meta',
    name: '',
    waba_id: '',
    phone_number_id: '',
    access_token: '',
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/whatsapp/numbers', {
            params: { path: { workspaceId: active.id } },
            body: { ...f, provider: f.provider as 'meta' },
          }),
        ),
      {
        onSuccess: () =>
          setF({ ...f, name: '', waba_id: '', phone_number_id: '', access_token: '' }),
      },
    )
  }
  return (
    <Card title={t('wa.setup.connect')}>
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <NativeSelect
          label={t('wa.setup.provider')}
          value={f.provider}
          onChange={(e) => setF({ ...f, provider: e.target.value })}
          options={[
            { value: 'meta', label: t('wa.setup.meta') },
            { value: 'simulated', label: t('wa.setup.simulatedOption') },
          ]}
        />
        <TextField
          label={t('wa.setup.name')}
          value={f.name}
          maxLength={160}
          onChange={(e) => setF({ ...f, name: e.target.value })}
          error={errors.name?.[0]}
        />
        {f.provider === 'meta' && (
          <>
            <TextField
              label={t('wa.setup.waba')}
              value={f.waba_id}
              onChange={(e) => setF({ ...f, waba_id: e.target.value })}
              error={errors.waba_id?.[0]}
            />
            <TextField
              label={t('wa.setup.phoneId')}
              value={f.phone_number_id}
              onChange={(e) => setF({ ...f, phone_number_id: e.target.value })}
              error={errors.phone_number_id?.[0]}
            />
            <TextField
              label={t('wa.setup.token')}
              hint={t('wa.setup.tokenHint')}
              type="password"
              autoComplete="off"
              value={f.access_token}
              onChange={(e) => setF({ ...f, access_token: e.target.value })}
              error={errors.access_token?.[0]}
            />
          </>
        )}
        {f.provider === 'simulated' && <Notice>{t('wa.setup.simulatedNote')}</Notice>}
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={f.name.trim() === '' ? t('wa.setup.nameFirst') : undefined}
          >
            {t('wa.setup.connectButton')}
          </Button>
        </div>
      </form>
    </Card>
  )
}

function Simulate({ numbers }: { numbers: WaNumber[] }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useWaAction(active.id)
  const [f, setF] = useState({
    number: numbers[0]?.id ?? '',
    from: '447700900123',
    name: 'Test customer',
    text: '',
  })
  return (
    <Card title={t('wa.setup.simulate')}>
      <form
        noValidate
        className="flex flex-col gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          action.mutate(
            async () =>
              unwrap(
                await api.POST('/workspaces/{workspaceId}/whatsapp/simulated/inbound', {
                  params: { path: { workspaceId: active.id } },
                  body: { phone_number_id: f.number, from: f.from, name: f.name, text: f.text },
                }),
              ),
            { onSuccess: () => setF({ ...f, text: '' }) },
          )
        }}
      >
        <p className="text-sm text-fg-muted">{t('wa.setup.simulateNote')}</p>
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('wa.setup.from')}
            value={f.from}
            onChange={(e) => setF({ ...f, from: e.target.value })}
          />
          <TextField
            label={t('wa.setup.customerName')}
            value={f.name}
            onChange={(e) => setF({ ...f, name: e.target.value })}
          />
        </div>
        {numbers.length > 1 && (
          <NativeSelect
            label={t('wa.flows.number')}
            value={f.number}
            onChange={(e) => setF({ ...f, number: e.target.value })}
            options={numbers.map((n) => ({ value: n.id, label: n.display_number }))}
          />
        )}
        <TextArea
          label={t('wa.setup.message')}
          rows={2}
          value={f.text}
          onChange={(e) => setF({ ...f, text: e.target.value })}
        />
        <FormAlert error={action.error} />
        <div>
          <Button
            type="submit"
            loading={action.isPending}
            unavailableReason={f.text.trim() === '' ? t('wa.inbox.writeFirst') : undefined}
          >
            {t('wa.setup.sendInbound')}
          </Button>
        </div>
      </form>
    </Card>
  )
}
