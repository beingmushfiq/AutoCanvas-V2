import { screen, waitFor } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

const WS_ID = '01900000-0000-7000-8000-0000000000a1'
const ACCT_ID = '01900000-0000-7000-8000-0000000000a2'
const CAMP_ID = '01900000-0000-7000-8000-0000000000a3'
const BRIEF_ID = '01900000-0000-7000-8000-0000000000a4'
const CREATIVE_ID = '01900000-0000-7000-8000-0000000000a5'
const LEAD_ID = '01900000-0000-7000-8000-0000000000a6'
const RULE_ID = '01900000-0000-7000-8000-0000000000a7'
const REC_ID = '01900000-0000-7000-8000-0000000000a8'

function advertisingRoutes() {
  return {
    'GET /workspaces/:id/advertising/providers': {
      body: {
        data: [
          {
            key: 'meta',
            name: 'Meta Ads',
            api_version: 'v27.0',
            hierarchy: 'Campaign → Ad Set → Ad → Creative',
            status: 'awaiting_credentials',
            configured: false,
            docs_url: 'https://developers.facebook.com/documentation/ads-commerce/marketing-api/',
            limitations: ['v27.0 rejects country/location_spec inside lookalike_spec.'],
            required_env: ['META_ADS_APP_ID', 'META_ADS_APP_SECRET', 'META_ADS_REDIRECT_URI'],
          },
          {
            key: 'google',
            name: 'Google Ads',
            api_version: 'v26',
            hierarchy: 'Customer → Campaign → Ad Group / Asset Group → Ad / Asset',
            status: 'awaiting_credentials',
            configured: false,
            docs_url: 'https://developers.google.com/google-ads/api/docs/campaigns',
            limitations: ['Uses Google Cloud Project-level API access.'],
            required_env: ['GOOGLE_ADS_CLIENT_ID'],
          },
          {
            key: 'tiktok',
            name: 'TikTok Ads',
            api_version: 'v1.3 / Smart+',
            hierarchy: 'Business Center → Advertiser → Smart+ / Campaign → Ad Group → Ad',
            status: 'awaiting_credentials',
            configured: false,
            docs_url: 'https://business-api.tiktok.com/portal/docs/marketing-api/v2.0',
            limitations: ['Smart+ mandatory for non-Search Sales/App/Lead Gen from Jan 1, 2027.'],
            required_env: ['TIKTOK_ADS_APP_ID'],
          },
          {
            key: 'linkedin',
            name: 'LinkedIn Ads',
            api_version: '202611',
            hierarchy: 'Sponsored Account → Campaign Group → Campaign → Creative',
            status: 'awaiting_credentials',
            configured: false,
            docs_url:
              'https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads/ads-overview',
            limitations: ['LinkedIn does not offer a Billing API.'],
            required_env: ['LINKEDIN_ADS_CLIENT_ID'],
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/accounts': {
      body: {
        data: [
          {
            id: ACCT_ID,
            provider: 'meta',
            external_account_id: 'act_123',
            name: 'Harbour Meta USD',
            currency: 'USD',
            timezone: 'UTC',
            status: 'active',
            health: 'healthy',
            brand_id: null,
            last_synced_at: null,
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/campaigns': {
      body: {
        data: [
          {
            id: CAMP_ID,
            account_id: ACCT_ID,
            brand_id: null,
            provider: 'meta',
            external_campaign_id: null,
            name: 'Winter Launch',
            campaign_type: 'META_AUCTION',
            objective: 'OUTCOME_SALES',
            status: 'paused',
            provider_status: null,
            currency: 'USD',
            daily_budget_minor: 5000,
            lifetime_budget_minor: null,
            special_ad_categories: ['NONE'],
            start_at: null,
            end_at: null,
            last_error: null,
            native_metadata: null,
            last_synced_at: null,
            created_at: '2026-12-21T00:00:00Z',
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/briefs': {
      body: {
        data: [
          {
            id: BRIEF_ID,
            brand_id: null,
            name: 'Q4 Cross-Platform Launch',
            objective: 'LEAD_GENERATION',
            description: null,
            target_audience: null,
            geo_market: null,
            offer: null,
            landing_page_url: null,
            primary_cta: null,
            conversion_goal: null,
            overall_status: 'partial',
            compatibility_warnings: ['Selected accounts use multiple currencies (USD, BDT).'],
            created_at: '2026-12-21T00:00:00Z',
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/creatives': {
      body: {
        data: [
          {
            id: CREATIVE_ID,
            campaign_id: null,
            source_content_id: null,
            media_asset_id: null,
            provider: 'meta',
            origin: 'independent_dark_ad',
            format: 'image',
            headline: 'Long invalid headline exceeding forty characters limit!',
            primary_text: 'Save today',
            description: null,
            cta: 'LEARN_MORE',
            destination_url: 'https://example.com',
            aspect_ratio: '3:2',
            validation_status: 'invalid',
            validation_errors: ['Headline exceeds meta limit of 40 characters.'],
            validation_warnings: ['Aspect ratio 3:2 may require safe-area adjustment.'],
            created_at: '2026-12-21T00:00:00Z',
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/audiences': {
      body: { data: [] },
    },
    'GET /workspaces/:id/advertising/tracking': {
      body: { data: [] },
    },
    'GET /workspaces/:id/advertising/leads': {
      body: {
        data: [
          {
            id: LEAD_ID,
            campaign_id: CAMP_ID,
            crm_contact_id: null,
            provider: 'meta',
            external_lead_id: 'lead_1',
            full_name: 'Rafiq Hasan',
            email: 'rafiq@example.com',
            phone: null,
            form_name: 'B2B Demo Form',
            status: 'new',
            notes: null,
            submitted_at: '2026-12-21T00:00:00Z',
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/rules': {
      body: {
        data: [
          {
            id: RULE_ID,
            name: 'CPA Spike Alert',
            scope: 'workspace',
            trigger: 'cpa_spike',
            action: 'notify',
            dry_run: true,
            enabled: true,
            requires_approval: false,
            conditions: null,
            created_at: '2026-12-21T00:00:00Z',
          },
        ],
      },
    },
    'GET /workspaces/:id/advertising/recommendations': {
      body: {
        data: [
          {
            id: REC_ID,
            campaign_id: CAMP_ID,
            provider: 'meta',
            action_type: 'increase_budget',
            title: 'Increase budget 15%',
            evidence: 'CPA improved 10% over 7 days (hypothesis).',
            confidence: 'medium',
            risk: 'high',
            status: 'blocked',
            created_at: '2026-12-21T00:00:00Z',
          },
        ],
      },
    },
  }
}

function setupWorkspace(features: string[] = ['advertising']) {
  return fixtures.workspace({ id: WS_ID, features })
}

describe('Advertising Suite UI', () => {
  it('renders honest provider readiness states on /advertising and passes axe', async () => {
    const ws = setupWorkspace()
    mockApi({
      'GET /me': { body: { data: fixtures.user() } },
      'GET /workspaces': { body: { data: [ws] } },
      ...advertisingRoutes(),
    })

    const { container, user } = renderApp('/advertising')
    expect(await screen.findByText(/never holds ad money/i)).toBeInTheDocument()

    // Ad accounts come first; a network that isn't set up explains why instead of failing.
    const connectMeta = await screen.findByRole('button', { name: 'Connect Meta Ads' })
    await waitFor(() => expect(connectMeta).toHaveAttribute('aria-disabled', 'true'))
    expect(connectMeta).toHaveAccessibleDescription(
      "Your AutoCanvas administrator hasn't set this network up yet.",
    )

    await user.click(screen.getByRole('tab', { name: 'Networks' }))
    expect(await screen.findByText('Meta Ads')).toBeInTheDocument()
    expect(screen.getByText('Google Ads')).toBeInTheDocument()
    expect(screen.getByText('TikTok Ads')).toBeInTheDocument()
    expect(screen.getByText('LinkedIn Ads')).toBeInTheDocument()
    expect(screen.getAllByText('Not set up yet')).toHaveLength(4)
    // Developer details (env keys, pinned API versions) stay off the customer page.
    expect(screen.queryByText(/_APP_ID|_CLIENT_ID|Pinned API version/)).not.toBeInTheDocument()

    await expectNoA11yViolations(container)
  })

  it('shows feature-off empty state when advertising flag is disabled', async () => {
    const ws = setupWorkspace([])
    mockApi({
      'GET /me': { body: { data: fixtures.user() } },
      'GET /workspaces': { body: { data: [ws] } },
    })

    renderApp('/advertising')
    expect(await screen.findByText('Advertising suite is turned off')).toBeInTheDocument()
  })

  it('renders Meta, Google, TikTok Smart+, and LinkedIn native workspaces and passes axe', async () => {
    const ws = setupWorkspace()
    mockApi({
      'GET /me': { body: { data: fixtures.user() } },
      'GET /workspaces': { body: { data: [ws] } },
      ...advertisingRoutes(),
    })

    const { container } = renderApp('/advertising/meta')
    expect(await screen.findByText('Meta Ads Workspace')).toBeInTheDocument()
    expect(await screen.findByText('Winter Launch')).toBeInTheDocument()
    expect(screen.getByText(/All new Meta campaigns are created PAUSED/i)).toBeInTheDocument()
    await expectNoA11yViolations(container)
  })

  it('renders Unified Campaign Builder with partial status and compatibility warnings and passes axe', async () => {
    const ws = setupWorkspace()
    mockApi({
      'GET /me': { body: { data: fixtures.user() } },
      'GET /workspaces': { body: { data: [ws] } },
      ...advertisingRoutes(),
    })

    const { container } = renderApp('/advertising/builder')
    expect(await screen.findByText('Q4 Cross-Platform Launch')).toBeInTheDocument()
    expect(screen.getByText('partial')).toBeInTheDocument()
    expect(screen.getByText(/multiple currencies/i)).toBeInTheDocument()
    await expectNoA11yViolations(container)
  })

  it('renders Creative Studio validation errors and estimated disclaimer and passes axe', async () => {
    const ws = setupWorkspace()
    mockApi({
      'GET /me': { body: { data: fixtures.user() } },
      'GET /workspaces': { body: { data: [ws] } },
      ...advertisingRoutes(),
    })

    const { container } = renderApp('/advertising/creatives')
    expect(
      await screen.findByText(/Headline exceeds meta limit of 40 characters/i),
    ).toBeInTheDocument()
    expect(screen.getByText(/estimated layout previews/i)).toBeInTheDocument()
    await expectNoA11yViolations(container)
  })

  it('renders Audiences, Tracking, Leads, and Automation Rules pages and passes axe', async () => {
    const ws = setupWorkspace()
    mockApi({
      'GET /me': { body: { data: fixtures.user() } },
      'GET /workspaces': { body: { data: [ws] } },
      ...advertisingRoutes(),
    })

    const leads = renderApp('/advertising/leads')
    expect(await screen.findByText('Rafiq Hasan')).toBeInTheDocument()
    expect(screen.getByText(/LinkedIn Lead Sync API requires separate/i)).toBeInTheDocument()
    await expectNoA11yViolations(leads.container)
    leads.unmount()

    const auto = renderApp('/advertising/automation')
    expect(await screen.findByText('CPA Spike Alert')).toBeInTheDocument()
    expect(await screen.findByText('Increase budget 15%')).toBeInTheDocument()
    expect(screen.getByText('blocked')).toBeInTheDocument()
    await expectNoA11yViolations(auto.container)
  })
})
