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
    <div className={cn('flex flex-col items-center gap-3 px-6 py-10 text-center', className)}>
      {Icon && (
        <span className="flex size-11 items-center justify-center rounded-full bg-surface-muted text-fg-muted">
          <Icon aria-hidden className="size-5" />
        </span>
      )}
      <Heading className="text-base font-semibold text-fg">{title}</Heading>
      {body && <p className="max-w-md text-sm text-fg-muted">{body}</p>}
      {action}
    </div>
  )
}
