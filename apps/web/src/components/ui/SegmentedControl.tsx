import { motion, useReducedMotion } from 'motion/react'
import { useId } from 'react'
import { cn } from '../../lib/cn.ts'

/**
 * A view switch for a toolbar (Month / Week / List): one choice at a time, announced as a radio
 * group, compact enough to sit beside filters. The selected pill slides between options.
 */
export function SegmentedControl<T extends string>({
  label,
  value,
  options,
  onChange,
}: {
  label: string
  value: T
  options: { value: T; label: string }[]
  onChange: (value: T) => void
}) {
  const pill = useId()
  const reduced = useReducedMotion()
  return (
    <div
      role="radiogroup"
      aria-label={label}
      className="inline-flex h-8 items-center rounded-control border border-border bg-surface-muted p-0.5"
    >
      {options.map((option) => {
        const selected = option.value === value
        return (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={selected}
            tabIndex={selected ? 0 : -1}
            onClick={() => onChange(option.value)}
            onKeyDown={(event) => {
              if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return
              event.preventDefault()
              const index = options.findIndex((o) => o.value === value)
              const step = event.key === 'ArrowRight' ? 1 : -1
              const next = options[(index + step + options.length) % options.length]
              if (next) {
                onChange(next.value)
                const buttons = event.currentTarget.parentElement?.querySelectorAll('button')
                buttons?.[options.indexOf(next)]?.focus()
              }
            }}
            className={cn(
              'relative h-full rounded-[4px] px-2.5 text-[13px] font-medium transition-colors',
              selected ? 'text-fg' : 'text-fg-muted hover:text-fg',
            )}
          >
            {selected && (
              <motion.span
                aria-hidden
                layoutId={pill}
                transition={
                  reduced ? { duration: 0 } : { type: 'spring', stiffness: 500, damping: 38 }
                }
                className="absolute inset-0 rounded-[4px] bg-surface shadow-[0_0_0_1px_var(--border)]"
              />
            )}
            <span className="relative">{option.label}</span>
          </button>
        )
      })}
    </div>
  )
}
