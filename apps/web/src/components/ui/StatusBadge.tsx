import { CircleCheck, CircleX, Info, Loader, TriangleAlert, type LucideIcon } from 'lucide-react'
import { cn } from '../../lib/cn.ts'

type Tone = 'success' | 'warning' | 'danger' | 'info' | 'pending'

const tones: Record<Tone, { icon: LucideIcon; className: string }> = {
  success: {
    icon: CircleCheck,
    className: 'bg-success/10 text-success border-success/20',
  },
  warning: {
    icon: TriangleAlert,
    className: 'bg-warning/10 text-warning border-warning/25',
  },
  danger: {
    icon: CircleX,
    className: 'bg-danger/10 text-danger border-danger/20',
  },
  info: {
    icon: Info,
    className: 'bg-info/10 text-info border-info/20',
  },
  pending: {
    icon: Loader,
    className: 'bg-surface-muted text-fg-muted border-border',
  },
}

/** Status shown with icon, tinted pill, and text — never colour alone. */
export function StatusBadge({ tone, children }: { tone: Tone; children: string }) {
  const { icon: Icon, className } = tones[tone]
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium tracking-[-0.01em] whitespace-nowrap',
        className,
      )}
    >
      <Icon aria-hidden className={cn('size-3.5 shrink-0', tone === 'pending' && 'animate-spin')} />
      <span>{children}</span>
    </span>
  )
}
