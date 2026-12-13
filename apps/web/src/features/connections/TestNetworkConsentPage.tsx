import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { AuthLayout } from '../auth/AuthLayout.tsx'
import { browser } from '../../lib/browser.ts'

const SCENARIOS = ['full', 'limited', 'personal', 'expiring'] as const

/**
 * Stand-in for a provider's consent screen, for the AutoCanvas Test Network only. It never talks
 * to a real network: it returns to AutoCanvas's callback with a code describing the chosen
 * scenario (and the PKCE challenge, so the server can verify it).
 */
export function TestNetworkConsentPage() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const [scenario, setScenario] = useState<(typeof SCENARIOS)[number]>('full')
  const state = params.get('state') ?? ''
  const challenge = params.get('code_challenge') ?? ''
  const redirect = params.get('redirect_uri') ?? ''
  // Only ever return to this app's own OAuth callback (no open redirect).
  const target = (() => {
    try {
      const url = new URL(redirect)
      return url.origin === window.location.origin &&
        url.pathname === '/api/v1/oauth/test_network/callback'
        ? url
        : null
    } catch {
      return null
    }
  })()

  const finish = (outcome: { code: string } | { error: string }) => {
    if (!target) return
    const next = new URL(target)
    next.search = new URLSearchParams({ state, ...outcome }).toString()
    browser.go(next.toString())
  }

  return (
    <AuthLayout
      title={t('connections.consent.title')}
      description={t('connections.consent.description')}
    >
      <div className="flex flex-col gap-4">
        <Notice tone="warning">
          <span className="font-medium">{t('connections.consent.banner')}</span>
        </Notice>
        {!target || !state || !challenge ? (
          <FormAlert message={t('connections.consent.invalid')} />
        ) : (
          <>
            <fieldset className="flex flex-col gap-2">
              <legend className="mb-1 text-sm font-medium text-fg">
                {t('connections.consent.scenario')}
              </legend>
              {SCENARIOS.map((s) => (
                <div
                  key={s}
                  className="flex items-start gap-2.5 rounded-control border border-border p-3 text-sm has-checked:border-accent"
                >
                  <input
                    id={`scenario-${s}`}
                    type="radio"
                    name="scenario"
                    value={s}
                    checked={scenario === s}
                    onChange={() => setScenario(s)}
                    aria-describedby={`scenario-${s}-body`}
                    className="mt-0.5 size-4 accent-(--accent)"
                  />
                  <div>
                    <label htmlFor={`scenario-${s}`} className="block font-medium text-fg">
                      {t(`connections.consent.scenarios.${s}.title`)}
                    </label>
                    <p id={`scenario-${s}-body`} className="text-fg-muted">
                      {t(`connections.consent.scenarios.${s}.body`)}
                    </p>
                  </div>
                </div>
              ))}
            </fieldset>
            <div className="flex justify-end gap-2">
              <Button variant="ghost" onClick={() => finish({ error: 'access_denied' })}>
                {t('connections.consent.deny')}
              </Button>
              <Button
                variant="primary"
                onClick={() => finish({ code: `tn.${scenario}.${challenge}` })}
              >
                {t('connections.consent.allow')}
              </Button>
            </div>
          </>
        )}
      </div>
    </AuthLayout>
  )
}
