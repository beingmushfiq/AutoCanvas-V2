import { describe, expect, it } from 'vitest'
import { utcToZonedLocal, zonedToUtc } from './timezones.ts'

describe('time zone helpers', () => {
  it('converts wall-clock time in a zone to UTC', () => {
    expect(zonedToUtc('2026-12-14T09:30', 'Asia/Dhaka')?.toISOString()).toBe(
      '2026-12-14T03:30:00.000Z',
    )
    expect(zonedToUtc('2026-07-01T12:00', 'America/New_York')?.toISOString()).toBe(
      '2026-07-01T16:00:00.000Z',
    ) // daylight time
    expect(zonedToUtc('2026-12-01T12:00', 'America/New_York')?.toISOString()).toBe(
      '2026-12-01T17:00:00.000Z',
    )
    expect(zonedToUtc('not a date', 'UTC')).toBeNull()
  })

  it('formats an instant for a datetime-local input in a zone', () => {
    expect(utcToZonedLocal(new Date('2026-12-14T03:30:00Z'), 'Asia/Dhaka')).toBe('2026-12-14T09:30')
  })
})
