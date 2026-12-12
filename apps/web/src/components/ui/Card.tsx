import type { HTMLAttributes, ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'

interface CardProps extends HTMLAttributes<HTMLElement> {
  title?: string
  actions?: ReactNode
  /** Heading level for the title, to keep the page outline correct. */
  headingLevel?: 2 | 3
}

export function Card({
  title,
  actions,
  headingLevel = 2,
  className,
  children,
  ...rest
}: CardProps) {
  const Heading = headingLevel === 2 ? 'h2' : 'h3'
  return (
    <section
      className={cn('rounded-card border border-border bg-surface p-5', className)}
      {...rest}
    >
      {(title || actions) && (
        <header className="mb-4 flex items-center justify-between gap-3">
          {title && <Heading className="text-sm font-semibold text-fg">{title}</Heading>}
          {actions}
        </header>
      )}
      {children}
    </section>
  )
}
