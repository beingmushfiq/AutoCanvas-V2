import { Slot } from 'radix-ui'
import {
  forwardRef,
  useId,
  type ButtonHTMLAttributes,
  type MouseEvent,
  type ReactNode,
} from 'react'
import { Loader } from 'lucide-react'
import { cn } from '../../lib/cn.ts'

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'accent'
type Size = 'sm' | 'md'

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant
  size?: Size
  loading?: boolean
  /** Renders child element (e.g. a router Link) with button styling. */
  asChild?: boolean
  icon?: ReactNode
  /**
   * Explains why the action is unavailable. The button stays focusable (aria-disabled) so
   * keyboard and screen-reader users can discover the reason; clicks do nothing.
   */
  unavailableReason?: string
  /** Where the unavailable-reason hint sits under the button; use start/end near screen edges. */
  hintAlign?: 'center' | 'start' | 'end'
}

const variants: Record<Variant, string> = {
  // Obsidian Ink primary in light, Crisp Ivory in dark — zero generic blue slop.
  primary:
    'bg-ink-btn text-ink-btn-fg shadow-card hover:opacity-92 active:scale-[0.98] active:opacity-100',
  accent:
    'bg-accent text-accent-contrast shadow-card hover:brightness-108 active:scale-[0.98] active:brightness-95',
  secondary:
    'border border-border bg-surface text-fg shadow-card hover:border-fg/20 hover:bg-surface-muted/70 active:scale-[0.98]',
  ghost: 'text-fg-muted hover:bg-surface-muted hover:text-fg active:scale-[0.98]',
  danger:
    'bg-danger text-white shadow-card hover:brightness-108 active:scale-[0.98] dark:text-canvas',
}

const hintAligns = {
  center: 'left-1/2 -translate-x-1/2',
  start: 'start-0',
  end: 'end-0',
} as const

const sizes: Record<Size, string> = {
  sm: 'h-8 gap-1.5 px-3 text-[13px]',
  md: 'h-9.5 gap-2 px-4 text-sm',
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
  {
    variant = 'secondary',
    size = 'md',
    loading = false,
    asChild = false,
    icon,
    unavailableReason,
    hintAlign = 'center',
    className,
    children,
    onClick,
    disabled,
    type,
    'aria-describedby': describedBy,
    ...rest
  },
  ref,
) {
  const reasonId = useId()
  const unavailable = Boolean(unavailableReason)
  const Component = asChild ? Slot.Root : 'button'

  const handleClick = (event: MouseEvent<HTMLButtonElement>) => {
    if (unavailable || loading) {
      event.preventDefault()
      return
    }
    onClick?.(event)
  }

  const button = (
    <Component
      ref={ref}
      type={asChild ? undefined : (type ?? 'button')}
      className={cn(
        'inline-flex shrink-0 items-center justify-center rounded-control font-medium tracking-[-0.01em] whitespace-nowrap transition-[transform,opacity,background-color,border-color,filter] duration-150 select-none',
        variants[variant],
        sizes[size],
        (unavailable || disabled) &&
          'cursor-not-allowed opacity-50 hover:opacity-50 active:scale-100',
        className,
      )}
      disabled={disabled}
      aria-disabled={unavailable || loading || undefined}
      aria-busy={loading || undefined}
      aria-describedby={unavailable ? reasonId : describedBy}
      onClick={handleClick}
      {...rest}
    >
      {asChild ? (
        children
      ) : (
        <>
          {loading ? <Loader aria-hidden className="size-4 animate-spin" /> : icon}
          {children}
        </>
      )}
    </Component>
  )

  if (!unavailable) return button

  return (
    <span className="group/unavailable relative inline-flex">
      {button}
      <span id={reasonId} hidden>
        {unavailableReason}
      </span>
      <span
        aria-hidden
        className={cn(
          'pointer-events-none absolute top-full z-50 mt-1.5 hidden w-max max-w-[min(16rem,calc(100vw-1rem))] rounded-lg bg-fg px-2.5 py-1.5 text-xs leading-snug font-normal whitespace-normal text-canvas shadow-float group-focus-within/unavailable:block group-hover/unavailable:block',
          hintAligns[hintAlign],
        )}
      >
        {unavailableReason}
      </span>
    </span>
  )
})
