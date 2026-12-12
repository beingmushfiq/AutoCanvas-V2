import i18n from './index.ts'

/**
 * Translates a key built at runtime (e.g. a role or audit action from the API), falling back
 * to a readable value when the key is unknown. Static keys should use t() for type checking.
 */
export function translateOr(key: string, fallback: string): string {
  return i18n.exists(key) ? i18n.t(key as never) : fallback
}
