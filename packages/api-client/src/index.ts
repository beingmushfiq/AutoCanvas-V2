import createClient, { type ClientOptions } from 'openapi-fetch'
import type { paths } from './generated/schema.ts'

export type { components, operations, paths } from './generated/schema.ts'

/**
 * Creates a typed client for the AutoCanvas API.
 *
 * Browser requests use the Sanctum session cookie, so credentials are always included.
 * Never pass provider tokens or other secrets through this client.
 */
export function createApiClient(options: ClientOptions = {}) {
  return createClient<paths>({ credentials: 'include', ...options })
}

export type ApiClient = ReturnType<typeof createApiClient>
