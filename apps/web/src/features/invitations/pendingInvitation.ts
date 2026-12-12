import { readStored, writeStored } from '../../lib/storage.ts'

/**
 * An invitation token waiting for the invitee to sign in or verify a new account (possibly in
 * another tab, from the verification email). It only works for the invited email address.
 */
const KEY = 'autocanvas.pendingInvitation'

export const pendingInvitation = {
  get: (): string | null => readStored(KEY),
  set: (token: string) => writeStored(KEY, token),
  clear: () => {
    try {
      window.localStorage.removeItem(KEY)
    } catch {
      // ignore
    }
  },
}
