import { Monitor, Moon, Sun, type LucideIcon } from 'lucide-react'
import { useId } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../lib/cn.ts'
import type { ThemePreference } from './theme.ts'
import { useTheme } from './useTheme.ts'

const options: { value: ThemePreference; icon: LucideIcon }[] = [
  { value: 'system', icon: Monitor },
  { value: 'light', icon: Sun },
  { value: 'dark', icon: Moon },
]

/**
 * Compact rounded three-way toggle (Design.md §6), built on native radio inputs so arrow keys,
 * right-to-left order and screen-reader semantics come from the browser. The sliding thumb
 * animates unless reduced motion is requested.
 */
export function ThemeToggle() {
  const { t } = useTranslation()
  const { preference, setPreference } = useTheme()
  const name = useId()
  const index = options.findIndex((option) => option.value === preference)

  return (
    <fieldset className="relative inline-flex h-8 items-center rounded-full border border-border bg-surface-muted p-0.5">
      <legend className="sr-only">{t('theme.label')}</legend>
      <span
        aria-hidden
        className="absolute top-0.5 bottom-0.5 start-0.5 w-7 rounded-full bg-surface shadow-sm transition-[inset-inline-start] duration-200 ease-out"
        style={{ insetInlineStart: `calc(0.125rem + ${index} * 1.75rem)` }}
      />
      {options.map(({ value, icon: Icon }) => {
        const selected = value === preference
        return (
          <label
            key={value}
            title={t(`theme.${value}`)}
            className={cn(
              'relative z-10 inline-flex size-7 cursor-pointer items-center justify-center rounded-full transition-colors duration-150 has-focus-visible:outline-2 has-focus-visible:outline-accent',
              selected ? 'text-fg' : 'text-fg-muted hover:text-fg',
            )}
          >
            <input
              type="radio"
              name={name}
              value={value}
              checked={selected}
              onChange={() => setPreference(value)}
              className="sr-only"
            />
            <Icon aria-hidden className="size-4" />
            <span className="sr-only">{t(`theme.${value}`)}</span>
          </label>
        )
      })}
    </fieldset>
  )
}
