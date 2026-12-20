import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { gbpKeys, type GbpLocation } from './gbpApi.ts'

/** Neutral, manual-share review-request campaigns (fixture-only; no incentives or gating). */
export function ReviewCampaignsCard({ locations }: { locations: GbpLocation[] }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [locationId, setLocationId] = useState(locations[0]?.id ?? '')
  const [name, setName] = useState('')
  const [message, setMessage] = useState('')
  const [reviewUrl, setReviewUrl] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)

  const campaigns = useQuery({
    queryKey: [...gbpKeys.all(active.id), 'campaigns'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/local-presence/campaigns', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  async function run(fn: () => Promise<unknown>) {
    setBusy(true)
    setError(null)
    try {
      await fn()
      await qc.invalidateQueries({ queryKey: [...gbpKeys.all(active.id), 'campaigns'] })
    } catch (e) {
      setError(e)
    } finally {
      setBusy(false)
    }
  }

  async function create(e: FormEvent) {
    e.preventDefault()
    await run(async () => {
      unwrap(
        await api.POST('/workspaces/{workspaceId}/local-presence/campaigns', {
          params: { path: { workspaceId: active.id } },
          body: {
            location_id: locationId || locations[0]?.id,
            name,
            message,
            review_url: reviewUrl,
            status: 'active',
          },
        }),
      )
      setName('')
      setMessage('')
      setReviewUrl('')
    })
  }

  return (
    <Card title={t('gbp.campaigns.title')}>
      <div className="mb-3">
        <Notice>{t('gbp.campaigns.note')}</Notice>
      </div>
      <FormAlert error={error} />
      <form onSubmit={create} className="mb-4 flex flex-col gap-2">
        <div className="grid gap-2 sm:grid-cols-2">
          <NativeSelect
            label={t('gbp.campaigns.location')}
            value={locationId || locations[0]?.id || ''}
            onChange={(e) => setLocationId(e.target.value)}
            options={locations.map((l) => ({ value: l.id, label: l.title }))}
          />
          <TextField
            label={t('gbp.campaigns.name')}
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
          />
        </div>
        <TextField
          label={t('gbp.campaigns.reviewUrl')}
          value={reviewUrl}
          onChange={(e) => setReviewUrl(e.target.value)}
          placeholder="https://g.page/r/..."
          required
        />
        <TextArea
          label={t('gbp.campaigns.message')}
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          rows={2}
          required
        />
        <div>
          <Button
            type="submit"
            disabled={busy || !name.trim() || !message.trim() || !reviewUrl.trim()}
          >
            {t('gbp.campaigns.create')}
          </Button>
        </div>
      </form>
      {(campaigns.data ?? []).length === 0 ? (
        <p className="text-sm text-fg-muted">{t('gbp.campaigns.none')}</p>
      ) : (
        <ul className="flex flex-col gap-2 text-sm">
          {campaigns.data?.map((c) => (
            <li
              key={c.id}
              className="flex flex-wrap items-center justify-between gap-2 rounded-card border border-border p-2.5"
            >
              <div>
                <p className="font-medium">{c.name}</p>
                <p className="text-xs text-fg-muted">{c.message}</p>
              </div>
              <div className="flex items-center gap-2">
                <span className="text-xs text-fg-muted tabular-nums">
                  {t('gbp.campaigns.sentCount', { count: c.sent_count })}
                </span>
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={busy}
                  onClick={() =>
                    run(() =>
                      api.PATCH('/workspaces/{workspaceId}/local-presence/campaigns/{campaignId}', {
                        params: { path: { workspaceId: active.id, campaignId: c.id } },
                        body: { sent_count: c.sent_count + 1 },
                      }),
                    )
                  }
                >
                  {t('gbp.campaigns.recordShare')}
                </Button>
                <Button
                  variant="ghost"
                  size="sm"
                  disabled={busy}
                  onClick={() =>
                    run(() =>
                      api.DELETE(
                        '/workspaces/{workspaceId}/local-presence/campaigns/{campaignId}',
                        {
                          params: { path: { workspaceId: active.id, campaignId: c.id } },
                        },
                      ),
                    )
                  }
                >
                  {t('gbp.campaigns.delete')}
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
