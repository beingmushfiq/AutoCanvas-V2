import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef } from 'react'
import { api, unwrap } from '../../lib/api.ts'
import { meQueryKey, useSignedInUser } from '../../features/auth/session.ts'
import { useTheme } from './useTheme.ts'

/**
 * Keeps the theme in step with the account (user_preferences.theme_mode): the saved choice is
 * applied on sign-in, and later changes on this device are saved back.
 */
export function ThemePreferenceSync() {
  const user = useSignedInUser()
  const queryClient = useQueryClient()
  const { preference, setPreference } = useTheme()
  const applied = useRef(false)
  const saved = user.preferences.theme_mode

  useEffect(() => {
    if (!applied.current) {
      applied.current = true
      if (saved !== preference) setPreference(saved)
      return
    }
    if (preference === saved) return
    void (async () => {
      try {
        const updated = unwrap(await api.PATCH('/me', { body: { theme_mode: preference } })).data
        queryClient.setQueryData(meQueryKey, updated)
      } catch {
        // The theme still applies locally; it will try to save again on the next change.
      }
    })()
  }, [preference, saved, setPreference, queryClient])

  return null
}
