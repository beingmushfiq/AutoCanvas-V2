import { useTranslation } from 'react-i18next'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { translateOr } from '../../i18n/dynamic.ts'
import type { Capability } from './connectionsApi.ts'

const tone = (status: Capability['status']) =>
  status === 'available'
    ? 'success'
    : status === 'temporarily_degraded' || status === 'unknown'
      ? 'warning'
      : 'danger'

/** What an account can do, each with a plain-language reason when it can't (no false affordances). */
export function CapabilityList({ capabilities }: { capabilities: Capability[] }) {
  const { t } = useTranslation()
  return (
    <ul className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
      {capabilities.map((c) => (
        <li key={c.key} className="flex flex-col gap-0.5 text-sm">
          <div className="flex items-center justify-between gap-2">
            <span className="text-fg">
              {translateOr(`connections.capabilities.${c.key.replaceAll('.', '_')}`, c.key)}
            </span>
            <StatusBadge tone={tone(c.status)}>
              {t(`connections.capabilityStatus.${c.status}`)}
            </StatusBadge>
          </div>
          {c.status !== 'available' && c.reason && (
            <p className="text-xs text-fg-muted">{c.reason}</p>
          )}
        </li>
      ))}
    </ul>
  )
}
