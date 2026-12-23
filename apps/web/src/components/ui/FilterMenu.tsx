import { Check, ChevronDown } from 'lucide-react'
import { DropdownMenu } from 'radix-ui'
import { cn } from '../../lib/cn.ts'

export interface FilterOption {
  value: string
  label: string
}

/**
 * A compact toolbar filter (DESIGN_CONTRACT §4): a chip that reads "Published: Any time" and opens a
 * menu of choices. The first option is the "no filter" default; any other choice marks the chip.
 */
export function FilterMenu({
  label,
  value,
  options,
  onChange,
  className,
}: {
  label: string
  value: string
  options: FilterOption[]
  onChange: (value: string) => void
  className?: string
}) {
  const selected = options.find((option) => option.value === value) ?? options[0]
  const filtered = selected !== undefined && selected.value !== options[0]?.value
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger
        aria-label={`${label}: ${selected?.label ?? ''}`}
        className={cn(
          'inline-flex h-8 items-center gap-1.5 rounded-control border px-2.5 text-[13px] whitespace-nowrap transition-colors data-[state=open]:bg-surface-muted',
          filtered
            ? 'border-border-strong bg-surface-muted text-fg'
            : 'border-border bg-surface text-fg-muted hover:text-fg',
          className,
        )}
      >
        <span className="text-fg-subtle">{label}:</span>
        <span className="font-medium">{selected?.label}</span>
        <ChevronDown aria-hidden className="size-3.5 text-fg-subtle" />
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content
          align="start"
          sideOffset={4}
          className="z-50 min-w-44 rounded-control border border-border bg-surface-raised p-1 shadow-float"
        >
          <DropdownMenu.RadioGroup value={value} onValueChange={onChange}>
            {options.map((option) => (
              <DropdownMenu.RadioItem
                key={option.value}
                value={option.value}
                className="relative flex h-8 cursor-default items-center rounded-md ps-8 pe-3 text-[13px] text-fg outline-none select-none data-highlighted:bg-surface-muted"
              >
                <DropdownMenu.ItemIndicator className="absolute start-2.5">
                  <Check aria-hidden className="size-3.5 text-fg" />
                </DropdownMenu.ItemIndicator>
                {option.label}
              </DropdownMenu.RadioItem>
            ))}
          </DropdownMenu.RadioGroup>
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  )
}
