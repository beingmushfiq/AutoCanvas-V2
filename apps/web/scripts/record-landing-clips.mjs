/**
 * Records the short product clips on the landing page (D-236) from the real app, using the local
 * fictional "Demo Studio" workspace (seeded by DemoWorkspaceBuilder). Needs the API on :8000 and
 * the web app on :5173 (pnpm dev, or the Laragon setup), and ffmpeg on PATH.
 *
 *   node scripts/record-landing-clips.mjs            (all clips)
 *   node scripts/record-landing-clips.mjs hub        (one clip)
 *
 * Writes public/landing/clip-<name>.mp4 / .webm / .jpg (poster). Nothing is sent or published:
 * the clips only browse, switch views and type without sending.
 */
import { chromium } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { mkdirSync, readdirSync, renameSync, rmSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'

const WEB = process.env.WEB_URL ?? 'http://localhost:5173'
const OUT = fileURLToPath(new URL('../public/landing/', import.meta.url))
const TMP = fileURLToPath(new URL('../.clips-tmp/', import.meta.url))
const SIZE = { width: 1280, height: 800 }

// A visible cursor (headless recordings have none) and no account banners in the frame.
const STAGE = `
  addEventListener('DOMContentLoaded', () => {
    const style = document.createElement('style')
    style.textContent = 'main#main > div:first-child{display:none!important}*{scrollbar-width:none}'
    document.head.appendChild(style)
    const c = document.createElement('div')
    c.style.cssText = 'position:fixed;z-index:99999;left:0;top:0;width:22px;height:22px;pointer-events:none;transition:transform .08s linear'
    c.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22"><path d="M4 2l16 9-7 2-3 7z" fill="#fff" stroke="#0b0f17" stroke-width="1.6" stroke-linejoin="round"/></svg>'
    document.body.appendChild(c)
    addEventListener('mousemove', (e) => { c.style.transform = 'translate(' + e.clientX + 'px,' + e.clientY + 'px)' })
    addEventListener('mousedown', () => { c.animate([{ scale: 1 }, { scale: 0.8 }, { scale: 1 }], { duration: 240 }) })
  })
`

async function signedInPage(browser, recordVideo) {
  const context = await browser.newContext({ viewport: SIZE, recordVideo, deviceScaleFactor: 1 })
  await context.addInitScript(STAGE)
  const page = await context.newPage()
  await page.goto(`${WEB}/sign-in`)
  const workspaceId = await page.evaluate(async () => {
    await fetch('/api/v1/auth/csrf-cookie', { credentials: 'include' })
    const xsrf = decodeURIComponent(
      document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.split('=')[1] ?? '',
    )
    const headers = {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-XSRF-TOKEN': xsrf,
    }
    // Fictional, local-only seed account (DatabaseSeeder).
    await fetch('/api/v1/auth/login', {
      method: 'POST',
      credentials: 'include',
      headers,
      body: JSON.stringify({ email: 'owner@autocanvas.test', password: 'local-demo-password' }),
    })
    const list = await (
      await fetch('/api/v1/workspaces', { credentials: 'include', headers })
    ).json()
    return list.data.find((w) => w.name === 'Demo Studio')?.id
  })
  await page.evaluate((id) => {
    localStorage.setItem('autocanvas.workspace', id)
    localStorage.setItem('autocanvas.locale', 'en')
  }, workspaceId)
  return { context, page }
}

const glide = async (page, locator) => {
  const box = await locator.boundingBox()
  if (box) await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 28 })
}
const click = async (page, locator) => {
  await glide(page, locator)
  await page.waitForTimeout(250)
  await locator.click()
  // Let the new view's data arrive, so the clip shows content rather than loading skeletons.
  await page.waitForLoadState('networkidle').catch(() => undefined)
}

const CLIPS = {
  async calendar(page, ready) {
    await page.goto(`${WEB}/calendar`)
    await page.waitForSelector('text=December', { timeout: 15000 })
    await page.waitForLoadState('networkidle')
    ready()
    await page.mouse.move(640, 700)
    await page.waitForTimeout(1200)
    await click(page, page.getByRole('radio', { name: 'Week' }))
    await page.waitForTimeout(1600)
    await click(page, page.getByRole('radio', { name: 'List' }))
    await page.waitForTimeout(1600)
    await glide(page, page.getByRole('link', { name: /Weekend pour-over class/ }).first())
    await page.waitForTimeout(800)
    await click(page, page.getByRole('radio', { name: 'Month' }))
    await page.waitForTimeout(1500)
  },
  async inbox(page, ready) {
    await page.goto(`${WEB}/inbox`)
    await page.waitForSelector('text=Tanvir Ahmed', { timeout: 15000 })
    await page.waitForLoadState('networkidle')
    ready()
    await page.mouse.move(400, 600)
    await page.waitForTimeout(1000)
    await click(page, page.getByRole('button', { name: /Farhana Islam/ }))
    await page.waitForTimeout(1200)
    await click(page, page.getByRole('button', { name: /Tanvir Ahmed/ }))
    await page.waitForTimeout(900)
    const reply = page.getByLabel('Your reply')
    await click(page, reply)
    await reply.pressSequentially('Yes! Cold brew is at both cafés from today.', { delay: 45 })
    await page.waitForTimeout(800)
    await glide(page, page.getByRole('button', { name: 'Send reply' }))
    await page.waitForTimeout(1400)
  },
  async hub(page, ready) {
    await page.goto(`${WEB}/social-hub`)
    await page.waitForSelector('text=Dhaka Café Journal', { timeout: 15000 })
    await page.waitForLoadState('networkidle')
    ready()
    await page.mouse.move(640, 500)
    await page.waitForTimeout(1000)
    await page.mouse.wheel(0, 380)
    await page.waitForTimeout(1300)
    await page.mouse.wheel(0, -380)
    await page.waitForTimeout(900)
    const search = page.getByRole('searchbox', { name: 'Search posts' })
    await click(page, search)
    await search.pressSequentially('coffee', { delay: 80 })
    await search.press('Enter')
    await page.waitForTimeout(1600)
    await click(page, page.getByRole('button', { name: /Clear search/ }))
    await page.waitForTimeout(1400)
  },
}

mkdirSync(OUT, { recursive: true })
const browser = await chromium.launch()
try {
  const only = process.argv[2]
  for (const [name, run] of Object.entries(CLIPS).filter(([n]) => !only || n === only)) {
    const started = Date.now()
    rmSync(TMP, { recursive: true, force: true })
    mkdirSync(TMP, { recursive: true })
    // Sign in without recording, then record a fresh page on the same session.
    const { context: signIn } = await signedInPage(browser)
    const state = await signIn.storageState()
    await signIn.close()
    const context = await browser.newContext({
      viewport: SIZE,
      storageState: state,
      recordVideo: { dir: TMP, size: SIZE },
    })
    await context.addInitScript(STAGE)
    const page = await context.newPage()
    console.log(`recording ${name}…`)
    const t0 = Date.now()
    let start = 1.2
    await run(page, () => {
      start = (Date.now() - t0) / 1000
    })
    await context.close()
    const raw = join(
      TMP,
      readdirSync(TMP).find((f) => f.endsWith('.webm')),
    )
    renameSync(raw, join(TMP, 'raw.webm'))
    const src = join(TMP, 'raw.webm')
    // Skip the page load (until the first view has its data), keep it small: H.264 for Safari, VP9 for the rest.
    execFileSync('ffmpeg', [
      '-y',
      '-loglevel',
      'error',
      '-ss',
      String(start),
      '-i',
      src,
      '-an',
      '-vf',
      'scale=1280:-2',
      '-c:v',
      'libx264',
      '-crf',
      '28',
      '-preset',
      'slow',
      '-pix_fmt',
      'yuv420p',
      '-movflags',
      '+faststart',
      join(OUT, `clip-${name}.mp4`),
    ])
    execFileSync('ffmpeg', [
      '-y',
      '-loglevel',
      'error',
      '-ss',
      String(start),
      '-i',
      src,
      '-an',
      '-vf',
      'scale=1280:-2',
      '-c:v',
      'libvpx-vp9',
      '-crf',
      '40',
      '-b:v',
      '0',
      join(OUT, `clip-${name}.webm`),
    ])
    // Poster from well into the clip, once the page has loaded.
    execFileSync('ffmpeg', [
      '-y',
      '-loglevel',
      'error',
      '-sseof',
      '-3',
      '-i',
      src,
      '-frames:v',
      '1',
      '-strict',
      'unofficial',
      '-q:v',
      '4',
      join(OUT, `clip-${name}.jpg`),
    ])
    console.log(`recorded clip-${name} in ${Math.round((Date.now() - started) / 1000)}s`)
  }
} finally {
  await browser.close()
  rmSync(TMP, { recursive: true, force: true })
}
