import { forwardRef } from 'react'
import { cn } from '../../lib/cn.ts'
import { Button, type ButtonProps } from './Button.tsx'
import { Tooltip } from './Tooltip.tsx'

interface IconButtonProps extends Omit<ButtonProps, 'children' | 'icon'> {
  /** Required: the accessible name, also shown as the tooltip. */
  label: string
  icon: ButtonProps['icon']
}

export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
  { label, icon, className, variant = 'ghost', unavailableReason, ...rest },
  ref,
) {
  const button = (
    <Button
      ref={ref}
      variant={variant}
      aria-label={label}
      className={cn('w-10 px-0', rest.size === 'sm' && 'w-8', className)}
      icon={icon}
      unavailableReason={unavailableReason}
      {...rest}
    />
  )
  // Button already wraps unavailable actions in a tooltip with the reason.
  return unavailableReason ? button : <Tooltip content={label}>{button}</Tooltip>
})
