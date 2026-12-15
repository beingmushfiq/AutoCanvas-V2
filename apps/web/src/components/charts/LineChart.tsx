import { useId, useState, type PointerEvent } from 'react'
import { useTranslation } from 'react-i18next'

export interface Point {
  date: string
  value: number | null
}

const W = 320
const H = 96
const PAD = { top: 8, right: 8, bottom: 18, left: 8 }

/**
 * A small single-series line chart (dataviz method: one series, no legend; 2px line; gaps where
 * nothing was collected, never drawn as zero; crosshair tooltip on hover; table view alongside).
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
  const id = useId()
  const [hover, setHover] = useState<number | null>(null)
  const known = points.filter((p) => p.value !== null).map((p) => p.value as number)
  const first = points[0]
  const last = points[points.length - 1]
  if (!first || !last || known.length === 0) return null

  const max = Math.max(...known)
  const min = Math.min(0, ...known)
  const x = (i: number) =>
    PAD.left +
    (points.length === 1
      ? (W - PAD.left - PAD.right) / 2
      : (i / (points.length - 1)) * (W - PAD.left - PAD.right))
  const y = (v: number) => PAD.top + (1 - (v - min) / (max - min || 1)) * (H - PAD.top - PAD.bottom)

  // Break the line wherever a day wasn't collected.
  const segments: string[] = []
  let current = ''
  points.forEach((p, i) => {
    if (p.value === null) {
      if (current) segments.push(current)
      current = ''
      return
    }
    current += `${current ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.value).toFixed(1)}`
  })
  if (current) segments.push(current)

  const onMove = (e: PointerEvent<SVGSVGElement>) => {
    const box = e.currentTarget.getBoundingClientRect()
    const rel = ((e.clientX - box.left) / box.width) * W
    const i = Math.round(((rel - PAD.left) / (W - PAD.left - PAD.right)) * (points.length - 1))
    setHover(Math.max(0, Math.min(points.length - 1, i)))
  }
  const day = (d: string) =>
    new Date(`${d}T00:00:00Z`).toLocaleDateString(i18n.language, {
      month: 'short',
      day: 'numeric',
      timeZone: 'UTC',
    })
  const hovered = hover === null ? null : (points[hover] ?? null)

  return (
    <div className="relative">
      <svg
        viewBox={`0 0 ${W} ${H}`}
        className="h-24 w-full touch-none"
        role="img"
        aria-labelledby={`${id}-t`}
        onPointerMove={onMove}
        onPointerLeave={() => setHover(null)}
        preserveAspectRatio="none"
      >
        <title id={`${id}-t`}>
          {t('analytics.chartLabel', {
            label,
            from: day(first.date),
            to: day(last.date),
          })}
        </title>
        <line
          x1={PAD.left}
          x2={W - PAD.right}
          y1={y(min)}
          y2={y(min)}
          className="stroke-(--border)"
          strokeWidth={1}
          vectorEffect="non-scaling-stroke"
        />
        {segments.map((d) => (
          <path
            key={d}
            d={d}
            fill="none"
            className="stroke-(--chart-1)"
            strokeWidth={2}
            strokeLinejoin="round"
            strokeLinecap="round"
            vectorEffect="non-scaling-stroke"
          />
        ))}
        {hovered && hover !== null && (
          <>
            <line
              x1={x(hover)}
              x2={x(hover)}
              y1={PAD.top}
              y2={H - PAD.bottom}
              className="stroke-(--fg-muted)"
              strokeWidth={1}
              strokeDasharray="2 2"
              vectorEffect="non-scaling-stroke"
            />
            {hovered.value !== null && (
              <circle
                cx={x(hover)}
                cy={y(hovered.value)}
                r={4}
                className="fill-(--chart-1) stroke-(--surface)"
                strokeWidth={2}
                vectorEffect="non-scaling-stroke"
              />
            )}
          </>
        )}
        <text x={PAD.left} y={H - 4} className="fill-(--fg-muted) text-[9px]">
          {day(first.date)}
        </text>
        <text x={W - PAD.right} y={H - 4} textAnchor="end" className="fill-(--fg-muted) text-[9px]">
          {day(last.date)}
        </text>
      </svg>
      {hovered && hover !== null && (
        <div
          role="presentation"
          className="pointer-events-none absolute top-full z-10 mt-1 -translate-x-1/2 rounded-control border border-border bg-surface px-2 py-1 text-xs whitespace-nowrap shadow-float"
          style={{ left: `${(x(hover) / W) * 100}%` }}
        >
          <span className="text-fg-muted">{day(hovered.date)}</span> ·{' '}
          <span className="font-medium tabular">
            {hovered.value === null ? t('analytics.notCollected') : format(hovered.value)}
          </span>
        </div>
      )}
    </div>
  )
}
