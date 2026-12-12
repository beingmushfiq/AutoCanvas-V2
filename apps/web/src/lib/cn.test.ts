import { describe, expect, it } from 'vitest'
import { cn } from './cn.ts'

describe('cn', () => {
  it('lets later spacing and size classes win', () => {
    expect(cn('h-10 px-4 text-sm', 'w-10 px-0')).toBe('h-10 text-sm w-10 px-0')
  })

  it('treats token colours as colours, not font sizes', () => {
    expect(cn('text-sm text-fg', 'text-accent')).toBe('text-sm text-accent')
    expect(cn('rounded-control', 'rounded-full')).toBe('rounded-full')
    expect(cn('bg-surface', 'bg-surface-muted')).toBe('bg-surface-muted')
  })
})
