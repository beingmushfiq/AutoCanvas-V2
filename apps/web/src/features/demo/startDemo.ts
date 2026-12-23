import { api, ApiError, unwrap } from '../../lib/api.ts'
import { ACTIVE_WORKSPACE_KEY } from '../workspaces/workspaceStore.ts'

export type DemoStage = 'check' | 'build' | 'open'
export type DemoProblem = 'limit' | 'busy' | 'signedIn' | 'failed'

interface TurnstileApi {
  render: (
    el: HTMLElement,
    options: {
      sitekey: string
      callback: (token: string) => void
      'error-callback': () => void
      appearance?: 'interaction-only'
    },
  ) => string
  remove: (id: string) => void
}

declare global {
  interface Window {
    turnstile?: TurnstileApi
  }
}

function solveProofOfWork(challenge: string, difficulty: number): Promise<string> {
  // Difficulty 0 accepts any answer (used when the server asks for no work, e.g. in tests).
  if (difficulty <= 0) return Promise.resolve('0')
  return new Promise((resolve, reject) => {
    const worker = new Worker(new URL('./pow.worker.ts', import.meta.url), { type: 'module' })
    worker.onmessage = (event: MessageEvent<{ solution: string | null }>) => {
      worker.terminate()
      if (event.data.solution) resolve(event.data.solution)
      else reject(new Error('no solution'))
    }
    worker.onerror = () => {
      worker.terminate()
      reject(new Error('worker failed'))
    }
    worker.postMessage({ challenge, difficulty })
  })
}

function loadTurnstile(): Promise<TurnstileApi> {
  if (window.turnstile) return Promise.resolve(window.turnstile)
  return new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
    script.async = true
    script.onload = () =>
      window.turnstile ? resolve(window.turnstile) : reject(new Error('turnstile'))
    script.onerror = () => reject(new Error('turnstile'))
    document.head.appendChild(script)
  })
}

async function turnstileToken(siteKey: string, host: HTMLElement): Promise<string> {
  const turnstile = await loadTurnstile()
  return new Promise((resolve, reject) => {
    const id = turnstile.render(host, {
      sitekey: siteKey,
      appearance: 'interaction-only',
      callback: (token) => {
        turnstile.remove(id)
        resolve(token)
      },
      'error-callback': () => {
        turnstile.remove(id)
        reject(new Error('turnstile'))
      },
    })
  })
}

/**
 * One click into the live demo (D-235): pass the bot check, have the server build a fictional
 * workspace and sign this browser into it, then open it with a full page load so the new session
 * and its cookies are used from the start.
 */
export async function startDemo(
  locale: string,
  onStage: (stage: DemoStage) => void,
  turnstileHost: HTMLElement | null,
): Promise<void> {
  onStage('check')
  const challenge = unwrap(await api.GET('/demo/challenge')).data
  const proof: { challenge?: string; solution?: string; turnstile_token?: string } = {}
  if (challenge.mode === 'turnstile' && challenge.site_key && turnstileHost) {
    proof.turnstile_token = await turnstileToken(challenge.site_key, turnstileHost)
  } else if (challenge.challenge && challenge.difficulty !== undefined) {
    proof.challenge = challenge.challenge
    proof.solution = await solveProofOfWork(challenge.challenge, challenge.difficulty)
  }

  onStage('build')
  const sandbox = unwrap(
    await api.POST('/demo/sandboxes', {
      body: { locale: locale === 'bn' ? 'bn' : 'en', ...proof },
    }),
  ).data

  onStage('open')
  window.localStorage.setItem(ACTIVE_WORKSPACE_KEY, sandbox.workspace_id)
  window.location.assign('/home?demo=welcome')
}

export function demoProblem(error: unknown): DemoProblem {
  if (error instanceof ApiError) {
    if (error.status === 429) return 'limit'
    if (error.status === 503) return 'busy'
    if (error.status === 409) return 'signedIn'
  }
  return 'failed'
}
