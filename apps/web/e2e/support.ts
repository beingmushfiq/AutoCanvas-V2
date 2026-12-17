import { expect, type Page } from '@playwright/test'

/** The local demo account from DatabaseSeeder (fictional, local only). */
export const OWNER = { email: 'owner@autocanvas.test', password: 'local-demo-password' }

export async function signIn(page: Page, next = '/home'): Promise<void> {
  await page.goto(`/sign-in?next=${encodeURIComponent(next)}`)
  await page.getByLabel('Email').fill(OWNER.email)
  await page.getByLabel('Password').fill(OWNER.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(new RegExp(`${next.replace(/[?]/g, '\\?')}$`))
}

/** A unique suffix so journeys can run again against the same database. */
export function unique(): string {
  return Math.random().toString(36).slice(2, 7)
}
