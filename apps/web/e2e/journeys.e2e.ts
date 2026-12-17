import { expect, test } from '@playwright/test'
import { signIn, unique } from './support.ts'

test('signs in and reaches the Growth hub from the navigation', async ({ page }) => {
  await signIn(page)
  await page.getByRole('navigation').getByRole('link', { name: 'Growth hub' }).click()
  await expect(page.getByRole('heading', { name: 'Growth hub', level: 1 })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Channels' })).toBeVisible()
})

test('answers a WhatsApp customer inside the reply window', async ({ page }) => {
  await signIn(page)
  await page.goto('/whatsapp?tab=setup')
  const connected = page.getByText(
    'A simulated number is connected: nothing is sent to real phones.',
  )
  // The setup tab shows either the connect form or the connected state. Connect only
  // when not already connected, so the journey can run again on the same database.
  await expect(page.getByLabel('Provider').or(connected).first()).toBeVisible()
  if (!(await connected.isVisible())) {
    await page.getByLabel('Provider').selectOption('simulated')
    await page.getByLabel('Display name').fill('Northwind Coffee')
    await page.getByRole('button', { name: 'Connect', exact: true }).click()
  }
  await expect(connected).toBeVisible()

  await page.getByLabel('Message', { exact: true }).fill('Do you deliver on Saturdays?')
  await page.getByRole('button', { name: 'Receive message' }).click()

  await page.goto('/whatsapp')
  await page.getByText('Do you deliver on Saturdays?').first().click()
  await page.getByLabel('Reply', { exact: true }).fill('Yes, every Saturday morning.')
  await page.getByRole('button', { name: 'Send', exact: true }).click()
  await expect(page.getByText('Delivered').first()).toBeVisible()
})

test('publishes a website release and rolls it back with a reason', async ({ page }) => {
  const name = `E2E site ${unique()}`
  await signIn(page, '/websites')
  await page.getByRole('button', { name: 'New site' }).click()
  await page.getByLabel('Site name').fill(name)
  await page.getByRole('button', { name: 'Create site' }).click()
  await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible()

  // A home page with one hero section, approved.
  await page.getByLabel('Title').fill('Home')
  await page.getByRole('button', { name: 'Add page' }).click()
  const editHeading = async (text: string): Promise<void> => {
    await page.getByLabel('Heading').first().fill(text)
    // Save and approve are one shared mutation; serialize them on the server
    // responses so approving never races an in-flight draft save.
    await Promise.all([
      page.waitForResponse(
        (r) => /\/pages\/[^/]+$/.test(r.url()) && r.request().method() === 'PATCH',
      ),
      page.getByRole('button', { name: 'Save draft' }).click(),
    ])
    await Promise.all([
      page.waitForResponse((r) => r.url().endsWith('/review') && r.request().method() === 'POST'),
      // Exact match: a non-exact 'Approve' also matches 'Show the approved version',
      // which appears once there is an approved revision to compare against.
      page.getByRole('button', { name: 'Approve', exact: true }).click(),
    ])
    await expect(page.getByRole('button', { name: 'Approve', exact: true })).toHaveCount(0)
  }
  await page.getByLabel('Section type').selectOption('hero')
  await page.getByRole('button', { name: 'Add section' }).click()
  await editHeading('First version')

  // Simulated hosting, then release 1.
  await page.getByRole('tab', { name: 'Publish' }).click()
  await page.getByRole('button', { name: 'Connect hosting' }).click()
  await page.getByRole('button', { name: 'Publish a new release' }).click()
  await expect(page.getByText('Release 1 · live')).toBeVisible()
  const liveUrl =
    (
      await page
        .getByText(/\/hosted\//)
        .first()
        .textContent()
    )?.trim() ?? ''
  expect(liveUrl).toContain('/hosted/')

  // Release 2 with a new heading, then roll back to release 1.
  await page.getByRole('tab', { name: 'Pages' }).click()
  await editHeading('Second version')
  await page.getByRole('tab', { name: 'Publish' }).click()
  await page.getByRole('button', { name: 'Publish a new release' }).click()
  await expect(page.getByText('Release 2 · live')).toBeVisible()

  const site = await page.context().newPage()
  await site.goto(liveUrl)
  await expect(site.getByRole('heading', { name: 'Second version' })).toBeVisible()

  await page.getByRole('button', { name: 'Restore this release' }).click()
  await page.getByLabel('Why are you rolling back?').fill('Wrong headline')
  await page.getByRole('button', { name: 'Restore release 1' }).click()
  await site.reload()
  await expect(site.getByRole('heading', { name: 'First version' })).toBeVisible()
})

test('replies to a review only after approval and explicit consent', async ({ page }) => {
  await signIn(page, '/local-presence')
  await page.getByLabel(/I confirm I am authorized/).check()
  await page.getByRole('button', { name: 'Connect the sample account' }).click()
  // Manage the location only if it is not already managed, so the journey is re-runnable.
  const manage = page.getByLabel('Manage Sample Cafe – Riverside')
  if (!(await manage.isChecked())) await manage.click()
  await expect(manage).toBeChecked()
  // Reviews are pulled only for managed locations, so sync before reading them.
  await Promise.all([
    page.waitForResponse(
      (r) =>
        r.url().includes('/local-presence/connections/') &&
        r.url().endsWith('/sync') &&
        r.request().method() === 'POST',
    ),
    page.getByRole('button', { name: 'Sync now' }).click(),
  ])

  await page.goto('/reviews')
  // Add a fresh, uniquely-worded review and reply to that one, so the journey can run
  // again on the same seeded database (a retry never finds its target already replied).
  const comment = `Waited on a busy Saturday (${unique()})`
  await page.getByText('Add a sample review').click()
  await page.getByLabel('Review text').fill(comment)
  await Promise.all([
    page.waitForResponse(
      (r) => r.url().endsWith('/fixture/reviews') && r.request().method() === 'POST',
    ),
    page.getByRole('button', { name: 'Add review' }).click(),
  ])
  await page.reload()
  await page.getByText(comment).first().click()
  await page
    .getByLabel('Draft reply')
    .fill('Sorry about the wait on Saturday. Please say hello next time.')
  // Save, approve and send are one shared mutation; serialize each on its server
  // response so the next control (which only renders once the reply advances state)
  // is never clicked while an earlier request is still in flight.
  await Promise.all([
    page.waitForResponse((r) => r.url().endsWith('/drafts') && r.request().method() === 'POST'),
    page.getByRole('button', { name: 'Save draft' }).click(),
  ])
  await Promise.all([
    page.waitForResponse((r) => r.url().endsWith('/approve') && r.request().method() === 'POST'),
    page.getByRole('button', { name: 'Approve', exact: true }).click(),
  ])

  const send = page.getByRole('button', { name: 'Send reply' })
  await expect(send).toHaveAttribute('aria-disabled', 'true')
  await page.getByLabel('I confirm publishing this reply on Google now').check()
  await Promise.all([
    page.waitForResponse((r) => r.url().endsWith('/send') && r.request().method() === 'POST'),
    send.click(),
  ])
  // The reply is sent; the simulated provider holds it for moderation until the
  // next sync, so the badge reads "Being moderated" immediately after sending.
  await expect(page.getByText('Being moderated')).toBeVisible()
})
