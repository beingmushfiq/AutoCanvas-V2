import { clsx, type ClassValue } from 'clsx'
import { extendTailwindMerge } from 'tailwind-merge'

// Teach tailwind-merge the design-token names from index.css so it resolves conflicts
// correctly (e.g. `text-fg` is a colour, not a font size; `rounded-card` is a radius).
const twMerge = extendTailwindMerge({
  extend: {
    theme: {
      color: [
        'canvas',
        'surface',
        'surface-raised',
        'surface-muted',
        'fg',
        'fg-muted',
        'border',
        'accent',
        'accent-contrast',
        'success',
        'warning',
        'danger',
        'info',
        'overlay',
      ],
      radius: ['control', 'card', 'dialog'],
      shadow: ['float'],
    },
  },
})

/** Joins conditional class names; later Tailwind classes override conflicting earlier ones. */
export function cn(...values: ClassValue[]): string {
  return twMerge(clsx(values))
}
