import type { LucideIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'

interface EmptyStateProps {
  icon?: LucideIcon
  title: string
  body?: string
  /** One primary action, optionally followed by a secondary link or button. */
  action?: ReactNode
  /** Heading level that fits the surrounding page outline. */
  headingLevel?: 2 | 3
  /** Inside a panel or table: less vertical space. */
  compact?: boolean
  /** Icon tone: neutral by default, danger for errors. */
  tone?: 'neutral' | 'danger'
  className?: string
}

/**
 * The shared empty state (DESIGN_CONTRACT §6): a line icon, a short sans title, one sentence and the
 * action that fills the space. It sits where the content would be, with no card around it.
 */
export function EmptyState({
  icon: Icon,
  title,
  body,
  action,
  headingLevel = 2,
  compact = false,
  tone = 'neutral',
  className,
}: EmptyStateProps) {
  const Heading = headingLevel === 2 ? 'h2' : 'h3'
  return (
    <div
      className={cn(
        'flex flex-col items-center gap-2 px-6 text-center',
        compact ? 'py-8' : 'py-16',
        className,
      )}
    >
      {Icon && (
        <span
          aria-hidden
          className={cn(
            'mb-1 flex size-9 items-center justify-center rounded-control border',
            tone === 'danger'
              ? 'border-danger/25 bg-danger/5 text-danger'
              : 'border-border bg-surface text-fg-muted',
          )}
        >
          <Icon className="size-4" />
        </span>
      )}
      <Heading className="text-[15px] leading-6 font-semibold text-fg">{title}</Heading>
      {body && <p className="max-w-sm text-[13px] leading-5 text-fg-muted">{body}</p>}
      {action && (
        <div className="mt-2 flex flex-wrap items-center justify-center gap-2">{action}</div>
      )}
    </div>
  )
}
