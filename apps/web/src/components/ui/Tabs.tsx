import { motion } from 'motion/react'
import { Tabs as RadixTabs } from 'radix-ui'
import { useId, useState, type ReactNode } from 'react'
import { studioSpring } from '../motion/motionTokens.ts'

interface TabsProps {
  label: string
  tabs: { value: string; label: string; content: ReactNode }[]
  defaultValue?: string
  /** Controlled mode, e.g. to keep the selected tab in the URL. */
  value?: string
  onValueChange?: (value: string) => void
}

/** Arrow-key navigable tabs with a spring-animated Editorial Amber underline indicator. */
export function Tabs({ label, tabs, defaultValue, value, onValueChange }: TabsProps) {
  const instanceId = useId()
  const [internalValue, setInternalValue] = useState(defaultValue ?? tabs[0]?.value ?? '')
  const activeValue = value !== undefined ? value : internalValue

  const handleChange = (next: string) => {
    if (value === undefined) setInternalValue(next)
    onValueChange?.(next)
  }

  return (
    <RadixTabs.Root value={activeValue} onValueChange={handleChange}>
      <RadixTabs.List
        aria-label={label}
        className="flex gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
      >
        {tabs.map((tab) => {
          const isActive = tab.value === activeValue
          return (
            <RadixTabs.Trigger
              key={tab.value}
              value={tab.value}
              className="relative -mb-px px-3.5 py-2.5 text-sm font-medium whitespace-nowrap text-fg-muted transition-colors hover:text-fg data-[state=active]:text-fg"
            >
              {tab.label}
              {isActive && (
                <motion.span
                  layoutId={`tab-underline-${instanceId}`}
                  transition={studioSpring}
                  aria-hidden
                  className="absolute inset-x-2 bottom-0 h-[2px] rounded-full bg-accent-anchor"
                />
              )}
            </RadixTabs.Trigger>
          )
        })}
      </RadixTabs.List>
      {tabs.map((tab) => (
        <RadixTabs.Content key={tab.value} value={tab.value} className="pt-5 outline-none">
          {tab.content}
        </RadixTabs.Content>
      ))}
    </RadixTabs.Root>
  )
}
