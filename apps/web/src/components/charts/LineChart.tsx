import { useId } from 'react'
import { useTranslation } from 'react-i18next'
import {
  Area,
  AreaChart,
  CartesianGrid,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'

export interface Point {
  date: string
  value: number | null
}

interface TooltipPayloadItem {
  value?: number | null
}

function StudioChartTooltip({
  active,
  payload,
  label: rawDate,
  formatDay,
  formatValue,
  notCollected,
}: {
  active?: boolean
  payload?: readonly TooltipPayloadItem[]
  label?: string | number
  formatDay: (d: string) => string
  formatValue: (n: number) => string
  notCollected: string
}) {
  if (!active || !payload || payload.length === 0) return null
  const val = payload[0]?.value
  return (
    <div className="rounded-control border border-border bg-surface-raised px-2.5 py-1.5 text-xs shadow-float">
      <p className="font-mono text-[10px] text-fg-muted">
        {typeof rawDate === 'string' ? formatDay(rawDate) : ''}
      </p>
      <p className="mt-0.5 font-mono font-semibold text-fg tabular">
        {val === null || val === undefined ? notCollected : formatValue(val)}
      </p>
    </div>
  )
}

/**
 * Interactive single-series studio chart powered by Recharts.
 * Breaks line cleanly where a day wasn't collected (`connectNulls={false}` — never drawn as zero),
 * uses Editorial Amber (`--chart-1`) with a delicate wash and crisp hairline tooltip.
 */
export function LineChart({
  points,
  label,
  format,
}: {
  points: Point[]
  label: string
  format: (n: number) => string
}) {
  const { t, i18n } = useTranslation()
  const gradientId = useId().replace(/:/g, '')
  const known = points.filter((p) => p.value !== null)
  const first = points[0]
  const last = points[points.length - 1]
  if (!first || !last || known.length === 0) return null

  const day = (d: string) =>
    new Date(`${d}T00:00:00Z`).toLocaleDateString(i18n.language, {
      month: 'short',
      day: 'numeric',
      timeZone: 'UTC',
    })

  const ariaLabel = t('analytics.chartLabel', {
    label,
    from: day(first.date),
    to: day(last.date),
  })

  return (
    <div role="img" aria-label={ariaLabel} className="h-28 w-full min-w-0">
      <ResponsiveContainer width="100%" height="100%" minWidth={120} minHeight={96}>
        <AreaChart data={points} margin={{ top: 8, right: 18, left: 12, bottom: 2 }}>
          <defs>
            <linearGradient id={`studio-fill-${gradientId}`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="var(--chart-1)" stopOpacity={0.2} />
              <stop offset="100%" stopColor="var(--chart-1)" stopOpacity={0} />
            </linearGradient>
          </defs>
          <CartesianGrid
            vertical={false}
            stroke="var(--border)"
            strokeDasharray="3 3"
            strokeOpacity={0.7}
          />
          <XAxis
            dataKey="date"
            tickFormatter={day}
            tickLine={false}
            axisLine={false}
            minTickGap={36}
            tick={{ fontSize: 10, fill: 'var(--text-secondary)', fontFamily: 'var(--font-mono)' }}
          />
          <YAxis hide domain={[0, 'auto']} />
          <Tooltip
            cursor={{ stroke: 'var(--border)', strokeWidth: 1, strokeDasharray: '3 3' }}
            content={
              <StudioChartTooltip
                formatDay={day}
                formatValue={format}
                notCollected={t('analytics.notCollected')}
              />
            }
          />
          <Area
            type="monotone"
            dataKey="value"
            stroke="var(--chart-1)"
            strokeWidth={2}
            fill={`url(#studio-fill-${gradientId})`}
            connectNulls={false}
            dot={false}
            activeDot={{ r: 4, fill: 'var(--chart-1)', stroke: 'var(--surface)', strokeWidth: 2 }}
            isAnimationActive={false}
          />
        </AreaChart>
      </ResponsiveContainer>
    </div>
  )
}
