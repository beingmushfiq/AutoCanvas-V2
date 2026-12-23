/// <reference lib="webworker" />
/**
 * Solves the demo's proof-of-work off the main thread: finds a number so that
 * sha256(challenge + ":" + number) starts with `difficulty` zero hex digits.
 */
const toHex = (buffer: ArrayBuffer) =>
  Array.from(new Uint8Array(buffer), (b) => b.toString(16).padStart(2, '0')).join('')

self.onmessage = async (event: MessageEvent<{ challenge: string; difficulty: number }>) => {
  const { challenge, difficulty } = event.data
  const prefix = '0'.repeat(difficulty)
  const encoder = new TextEncoder()
  for (let i = 0; i < 50_000_000; i++) {
    const digest = await crypto.subtle.digest('SHA-256', encoder.encode(`${challenge}:${i}`))
    if (toHex(digest).startsWith(prefix)) {
      self.postMessage({ solution: String(i) })
      return
    }
  }
  self.postMessage({ solution: null })
}
