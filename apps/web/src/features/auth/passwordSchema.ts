import { z } from 'zod'

/** Mirrors the API rule (Rules::password): length over composition, 12–128 characters. */
export const newPassword = z.string().min(12).max(128)

/** Spread into a z.object() together with `.refine(passwordsMatch, confirmationIssue)`. */
export const newPasswordFields = { password: newPassword, password_confirmation: z.string() }

export const passwordsMatch = (v: { password: string; password_confirmation: string }) =>
  v.password === v.password_confirmation

export const confirmationIssue = { path: ['password_confirmation'], message: 'mismatch' }
