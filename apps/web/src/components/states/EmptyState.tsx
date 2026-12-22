import type { LucideIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'

interface EmptyStateProps {
  icon?: LucideIcon
  title: string
  body?: string
  action?: ReactNode
  /** Heading level that fits the surrounding page outline. */
  headingLevel?: 2 | 3
  className?: string
}

/**
 * Editorial Studio empty state echoing the overlapping architectural canvas frames
 * and Editorial Amber focal dot from the AutoCanvas brand mark.
 */
export function EmptyState({
  icon: Icon,
  title,
  body,
  action,
  headingLevel = 2,
  className,
}: EmptyStateProps) {
  const Heading = headingLevel === 2 ? 'h2' : 'h3'
  return (
    <div
      className={cn(
        'studio-grid flex flex-col items-center gap-3 rounded-card border border-dashed border-border/90 bg-surface/60 px-6 py-12 text-center',
        className,
      )}
    >
      <div aria-hidden className="relative mb-1 flex size-14 items-center justify-center">
        <span className="absolute top-0 start-0 size-10 rounded-[10px] border border-border bg-surface-muted/70" />
        <span className="relative flex size-10 translate-x-1.5 translate-y-1.5 items-center justify-center rounded-[10px] border border-border bg-surface text-fg-muted shadow-card">
          {Icon ? (
            <Icon className="size-4.5" />
          ) : (
            <span className="size-2 rounded-full bg-accent-anchor" />
          )}
        </span>
        <span className="absolute top-2.5 start-2.5 size-2 rounded-full bg-accent-anchor ring-2 ring-surface" />
      </div>
      <Heading className="font-editorial text-[26px] leading-tight text-fg">{title}</Heading>
      {body && <p className="max-w-md text-sm leading-relaxed text-fg-muted">{body}</p>}
      {action && <div className="mt-1">{action}</div>}
    </div>
  )
}
