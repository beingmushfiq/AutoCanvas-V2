import { useTranslation } from 'react-i18next'

const NETWORK_TONE: Record<string, string> = {
  IG: 'bg-[#c13584] text-white',
  FB: 'bg-[#1877f2] text-white',
  in: 'bg-[#0a66c2] text-white',
  TT: 'bg-fg text-canvas',
  WA: 'bg-[#25d366] text-[#0b0f17]',
  Web: 'bg-fg-muted text-canvas',
}

/** A network's short mark in its own colour (identity, not decoration). */
export function NetBadge({ network }: { network: string }) {
  return (
    <span
      className={`inline-flex h-4 min-w-4 items-center justify-center rounded-[4px] px-1 text-[9px] font-semibold ${NETWORK_TONE[network] ?? 'bg-surface-muted text-fg-muted'}`}
    >
      {network}
    </span>
  )
}

/** Marks an illustration as sample data so it is never read as a live number. */
export function SampleChip() {
  const { t } = useTranslation()
  return (
    <span className="rounded-full border border-border px-2 py-0.5 text-[10px] font-medium text-fg-subtle">
      {t('public.landing.services.mock.sample')}
    </span>
  )
}
