import { CircleCheck, CircleX, Info, Loader, TriangleAlert, type LucideIcon } from 'lucide-react'
import { cn } from '../../lib/cn.ts'

type Tone = 'success' | 'warning' | 'danger' | 'info' | 'pending'

const tones: Record<Tone, { icon: LucideIcon; className: string }> = {
  success: { icon: CircleCheck, className: 'text-success' },
  warning: { icon: TriangleAlert, className: 'text-warning' },
  danger: { icon: CircleX, className: 'text-danger' },
  info: { icon: Info, className: 'text-info' },
  pending: { icon: Loader, className: 'text-fg-muted' },
}

/** Status shown with icon and text, never colour alone (Design.md §2). */
export function StatusBadge({ tone, children }: { tone: Tone; children: string }) {
  const { icon: Icon, className } = tones[tone]
  return (
    <span className={cn('inline-flex items-center gap-1.5 text-sm font-medium', className)}>
      <Icon aria-hidden className={cn('size-4', tone === 'pending' && 'animate-spin')} />
      <span>{children}</span>
    </span>
  )
}
