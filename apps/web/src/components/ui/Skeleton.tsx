import { cn } from '../../lib/cn.ts'

/** Decorative placeholder; pair with a LoadingState or aria-busy region for screen readers. */
export function Skeleton({ className }: { className?: string }) {
  return <div aria-hidden className={cn('animate-pulse rounded-md bg-surface-muted', className)} />
}
