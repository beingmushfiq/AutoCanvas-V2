import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import type { components } from '@autocanvas/api-client'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { api, unwrap } from '../../lib/api.ts'

type Preference = components['schemas']['NotificationPreference']
const key = ['me', 'notification-preferences']

/** Choose in-app and email delivery per notification type (E09-03). Changes save immediately. */
export function NotificationSettings() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const prefs = useQuery({
    queryKey: key,
    queryFn: async () => unwrap(await api.GET('/me/notification-preferences')).data,
  })
  const save = useMutation({
    mutationFn: async (next: Preference[]) =>
      unwrap(await api.PUT('/me/notification-preferences', { body: { preferences: next } })).data,
    onSuccess: (data) => queryClient.setQueryData(key, data),
  })
  const rows = prefs.data ?? []
  const toggle = (type: Preference['type'], field: 'in_app' | 'email') =>
    save.mutate(rows.map((r) => (r.type === type ? { ...r, [field]: !r[field] } : r)))

  return (
    <Card title={t('settings.notifications.title')}>
      <p className="mb-3 text-sm text-fg-muted">{t('settings.notifications.description')}</p>
      <FormAlert error={save.error} />
      <table className="w-full text-sm">
        <caption className="sr-only">{t('settings.notifications.title')}</caption>
        <thead className="text-xs text-fg-muted">
          <tr>
            <th scope="col" className="py-1 text-start font-medium">
              {t('settings.notifications.when')}
            </th>
            <th scope="col" className="py-1 text-center font-medium">
              {t('settings.notifications.inApp')}
            </th>
            <th scope="col" className="py-1 text-center font-medium">
              {t('settings.notifications.email')}
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {rows.map((r) => (
            <tr key={r.type}>
              <th scope="row" className="py-2 text-start font-normal">
                {t(`settings.notifications.types.${r.type}`)}
              </th>
              {(['in_app', 'email'] as const).map((f) => (
                <td key={f} className="py-2 text-center">
                  <input
                    type="checkbox"
                    className="size-4 accent-(--accent)"
                    aria-label={`${t(`settings.notifications.types.${r.type}`)}: ${f === 'email' ? t('settings.notifications.email') : t('settings.notifications.inApp')}`}
                    checked={r[f]}
                    disabled={save.isPending}
                    onChange={() => toggle(r.type, f)}
                  />
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </Card>
  )
}
