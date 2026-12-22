import { motion } from 'motion/react'
import { Lock } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { studioSpring } from '../../components/motion/motionTokens.ts'
import { cn } from '../../lib/cn.ts'

interface AiAutonomyGaugeProps {
  value: number
  onChange?: (level: number) => void
  readOnly?: boolean
  className?: string
}

const LEVELS = [
  { level: 1, short: 'L1', tone: 'text-success' },
  { level: 2, short: 'L2', tone: 'text-info' },
  { level: 3, short: 'L3', tone: 'text-warning' },
  { level: 4, short: 'L4', tone: 'text-accent' },
] as const

/**
 * Tactile, animated AI Autonomy Gauge (Levels 1–4) with persistent budget hard-block indicator.
 * Zero autonomous budget increases are ever permitted at any level.
 */
export function AiAutonomyGauge({
  value,
  onChange,
  readOnly = false,
  className,
}: AiAutonomyGaugeProps) {
  const { t } = useTranslation()
  const activeLevel = Math.min(4, Math.max(1, value)) as 1 | 2 | 3 | 4
  const levelDescriptions: Record<1 | 2 | 3 | 4, string> = {
    1: t('advertising.guardrails.levels.1'),
    2: t('advertising.guardrails.levels.2'),
    3: t('advertising.guardrails.levels.3'),
    4: t('advertising.guardrails.levels.4'),
  }

  return (
    <div
      className={cn(
        'flex flex-col gap-3 rounded-card border border-border bg-surface p-4 shadow-card',
        className,
      )}
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
          {t('advertising.guardrails.autonomyLevel')}
        </span>
        <span className="inline-flex items-center gap-1.5 rounded-full border border-warning/25 bg-warning/10 px-2.5 py-0.5 font-mono text-[10px] font-medium text-warning">
          <Lock aria-hidden className="size-3" />
          Budget hard-block ON
        </span>
      </div>

      <div
        role={readOnly ? undefined : 'radiogroup'}
        aria-label={t('advertising.guardrails.autonomyLevel')}
        className="relative grid grid-cols-4 gap-1 rounded-control border border-border bg-surface-muted/65 p-1"
      >
        {LEVELS.map((item) => {
          const selected = item.level === activeLevel
          return (
            <button
              key={item.level}
              type="button"
              role={readOnly ? undefined : 'radio'}
              aria-checked={readOnly ? undefined : selected}
              disabled={readOnly}
              onClick={() => onChange?.(item.level)}
              className={cn(
                'relative z-10 flex h-9 flex-col items-center justify-center rounded-[7px] font-mono text-xs font-semibold transition-colors',
                selected ? 'text-fg' : 'text-fg-muted hover:text-fg',
                readOnly && 'cursor-default',
              )}
            >
              {selected && (
                <motion.span
                  layoutId="ai-autonomy-pill"
                  transition={studioSpring}
                  aria-hidden
                  className="absolute inset-0 rounded-[7px] border border-border bg-surface shadow-card"
                />
              )}
              <span className={cn('relative z-10', selected && item.tone)}>{item.short}</span>
            </button>
          )
        })}
      </div>

      <p className="text-xs leading-relaxed text-fg-muted">{levelDescriptions[activeLevel]}</p>
    </div>
  )
}
