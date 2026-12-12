import { CircleCheck, Info, TriangleAlert } from 'lucide-react'
import type { ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'

const tones = {
  info: { icon: Info, className: 'border-info/40 bg-info/8', iconClass: 'text-info' },
  success: {
    icon: CircleCheck,
    className: 'border-success/40 bg-success/8',
    iconClass: 'text-success',
  },
  warning: {
    icon: TriangleAlert,
    className: 'border-warning/50 bg-warning/10',
    iconClass: 'text-warning',
  },
} as const

/** Inline, persistent message with icon and text (never colour alone). */
export function Notice({
  tone = 'info',
  children,
  action,
}: {
  tone?: keyof typeof tones
  children: ReactNode
  action?: ReactNode
}) {
  const { icon: Icon, className, iconClass } = tones[tone]
  return (
    <div
      role="status"
      className={cn(
        'flex flex-wrap items-center gap-3 rounded-control border p-3 text-sm text-fg',
        className,
      )}
    >
      <Icon aria-hidden className={cn('size-4 shrink-0', iconClass)} />
      <div className="min-w-0 flex-1">{children}</div>
      {action}
    </div>
  )
}
