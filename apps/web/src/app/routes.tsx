/* eslint-disable react/only-export-components */
import { lazy, Suspense, type ReactNode } from 'react'
import { type RouteObject } from 'react-router'
import { RequireAuth } from '../features/auth/RequireAuth.tsx'
import { allModules } from './navigation.ts'
import { NotFoundPage } from './pages/NotFoundPage.tsx'
import { RootRoute } from './pages/RootRoute.tsx'
import { RouteErrorPage } from './pages/RouteErrorPage.tsx'
import { RouteFallback } from './RouteFallback.tsx'
import { AppShell } from './shell/AppShell.tsx'

// Route-level code splitting for fast initial PWA load.
const FaqPage = lazy(() =>
  import('../features/public/PublicInfoPages.tsx').then((m) => ({ default: m.FaqPage })),
)
const PrivacyPage = lazy(() =>
  import('../features/public/PublicInfoPages.tsx').then((m) => ({ default: m.PrivacyPage })),
)
const TermsPage = lazy(() =>
  import('../features/public/PublicInfoPages.tsx').then((m) => ({ default: m.TermsPage })),
)
const SignInPage = lazy(() =>
  import('../features/auth/SignInPage.tsx').then((m) => ({ default: m.SignInPage })),
)
const SignUpPage = lazy(() =>
  import('../features/auth/SignUpPage.tsx').then((m) => ({ default: m.SignUpPage })),
)
const VerifyEmailPage = lazy(() =>
  import('../features/auth/VerifyEmailPage.tsx').then((m) => ({ default: m.VerifyEmailPage })),
)
const ForgotPasswordPage = lazy(() =>
  import('../features/auth/ForgotPasswordPage.tsx').then((m) => ({
    default: m.ForgotPasswordPage,
  })),
)
const ResetPasswordPage = lazy(() =>
  import('../features/auth/ResetPasswordPage.tsx').then((m) => ({ default: m.ResetPasswordPage })),
)
const AcceptInvitationPage = lazy(() =>
  import('../features/invitations/AcceptInvitationPage.tsx').then((m) => ({
    default: m.AcceptInvitationPage,
  })),
)
const TestNetworkConsentPage = lazy(() =>
  import('../features/connections/TestNetworkConsentPage.tsx').then((m) => ({
    default: m.TestNetworkConsentPage,
  })),
)
const AdminPage = lazy(() =>
  import('../features/admin/AdminPage.tsx').then((m) => ({ default: m.AdminPage })),
)
const HomePage = lazy(() =>
  import('../features/home/HomePage.tsx').then((m) => ({ default: m.HomePage })),
)
const TeamPage = lazy(() =>
  import('../features/team/TeamPage.tsx').then((m) => ({ default: m.TeamPage })),
)
const BrandsPage = lazy(() =>
  import('../features/brands/BrandsPage.tsx').then((m) => ({ default: m.BrandsPage })),
)
const BrandDetailPage = lazy(() =>
  import('../features/brands/BrandDetailPage.tsx').then((m) => ({ default: m.BrandDetailPage })),
)
const LibraryPage = lazy(() =>
  import('../features/content/LibraryPage.tsx').then((m) => ({ default: m.LibraryPage })),
)
const ComposerPage = lazy(() =>
  import('../features/content/ComposerPage.tsx').then((m) => ({ default: m.ComposerPage })),
)
const CalendarPage = lazy(() =>
  import('../features/calendar/CalendarPage.tsx').then((m) => ({ default: m.CalendarPage })),
)
const SocialHubPage = lazy(() =>
  import('../features/feed/SocialHubPage.tsx').then((m) => ({ default: m.SocialHubPage })),
)
const DiscoverPage = lazy(() =>
  import('../features/feed/DiscoverPage.tsx').then((m) => ({ default: m.DiscoverPage })),
)
const AiStudioPage = lazy(() =>
  import('../features/ai/AiStudioPage.tsx').then((m) => ({ default: m.AiStudioPage })),
)
const InboxPage = lazy(() =>
  import('../features/inbox/InboxPage.tsx').then((m) => ({ default: m.InboxPage })),
)
const AnalyticsPage = lazy(() =>
  import('../features/analytics/AnalyticsPage.tsx').then((m) => ({ default: m.AnalyticsPage })),
)
const AutomationPage = lazy(() =>
  import('../features/automation/AutomationPage.tsx').then((m) => ({ default: m.AutomationPage })),
)
const WorkflowEditorPage = lazy(() =>
  import('../features/automation/WorkflowEditorPage.tsx').then((m) => ({
    default: m.WorkflowEditorPage,
  })),
)
const BillingPage = lazy(() =>
  import('../features/billing/BillingPage.tsx').then((m) => ({ default: m.BillingPage })),
)
const SimulatedCheckoutPage = lazy(() =>
  import('../features/billing/SimulatedCheckoutPage.tsx').then((m) => ({
    default: m.SimulatedCheckoutPage,
  })),
)
const AgencyPage = lazy(() =>
  import('../features/agency/AgencyPage.tsx').then((m) => ({ default: m.AgencyPage })),
)
const UgcStudioPage = lazy(() =>
  import('../features/ugc/UgcStudioPage.tsx').then((m) => ({ default: m.UgcStudioPage })),
)
const CampaignPage = lazy(() =>
  import('../features/ugc/CampaignPage.tsx').then((m) => ({ default: m.CampaignPage })),
)
const DeliverablePage = lazy(() =>
  import('../features/ugc/DeliverablePage.tsx').then((m) => ({ default: m.DeliverablePage })),
)
const WhatsAppPage = lazy(() =>
  import('../features/whatsapp/WhatsAppPage.tsx').then((m) => ({ default: m.WhatsAppPage })),
)
const WebsitesPage = lazy(() =>
  import('../features/websites/WebsitesPage.tsx').then((m) => ({ default: m.WebsitesPage })),
)
const SitePage = lazy(() =>
  import('../features/websites/SitePage.tsx').then((m) => ({ default: m.SitePage })),
)
const LocalPresencePage = lazy(() =>
  import('../features/local/LocalPresencePage.tsx').then((m) => ({
    default: m.LocalPresencePage,
  })),
)
const ReviewsPage = lazy(() =>
  import('../features/local/ReviewsPage.tsx').then((m) => ({ default: m.ReviewsPage })),
)
const GrowthPage = lazy(() =>
  import('../features/growth/GrowthPage.tsx').then((m) => ({ default: m.GrowthPage })),
)
const CrmPage = lazy(() =>
  import('../features/crm/CrmPage.tsx').then((m) => ({ default: m.CrmPage })),
)
const AdvertisingPage = lazy(() =>
  import('../features/advertising/AdvertisingPage.tsx').then((m) => ({
    default: m.AdvertisingPage,
  })),
)
const UnifiedBuilderPage = lazy(() =>
  import('../features/advertising/UnifiedBuilderPage.tsx').then((m) => ({
    default: m.UnifiedBuilderPage,
  })),
)
const CreativeStudioPage = lazy(() =>
  import('../features/advertising/CreativeStudioPage.tsx').then((m) => ({
    default: m.CreativeStudioPage,
  })),
)
const AudiencesPage = lazy(() =>
  import('../features/advertising/GrowthCenterPage.tsx').then((m) => ({
    default: m.AudiencesPage,
  })),
)
const ConversionTrackingPage = lazy(() =>
  import('../features/advertising/GrowthCenterPage.tsx').then((m) => ({
    default: m.ConversionTrackingPage,
  })),
)
const AdLeadsPage = lazy(() =>
  import('../features/advertising/GrowthCenterPage.tsx').then((m) => ({
    default: m.AdLeadsPage,
  })),
)
const AutomationRulesPage = lazy(() =>
  import('../features/advertising/AutomationRulesPage.tsx').then((m) => ({
    default: m.AutomationRulesPage,
  })),
)
const PlatformWorkspacePage = lazy(() =>
  import('../features/advertising/PlatformWorkspacePage.tsx').then((m) => ({
    default: m.PlatformWorkspacePage,
  })),
)
const NotificationsPage = lazy(() =>
  import('../features/notifications/NotificationsPage.tsx').then((m) => ({
    default: m.NotificationsPage,
  })),
)
const SettingsPage = lazy(() =>
  import('../features/settings/SettingsPage.tsx').then((m) => ({ default: m.SettingsPage })),
)
const ModulePlaceholderPage = lazy(() =>
  import('../features/placeholder/ModulePlaceholderPage.tsx').then((m) => ({
    default: m.ModulePlaceholderPage,
  })),
)

function withSuspense(node: ReactNode) {
  return <Suspense fallback={<RouteFallback />}>{node}</Suspense>
}

export const routes: RouteObject[] = [
  // Public pages (own layout, crawlable by search & AI engines; signed-in `/` redirects to app).
  { path: '/', element: <RootRoute />, errorElement: <RouteErrorPage /> },
  { path: 'faq', element: withSuspense(<FaqPage />), errorElement: <RouteErrorPage /> },
  { path: 'privacy', element: withSuspense(<PrivacyPage />), errorElement: <RouteErrorPage /> },
  { path: 'terms', element: withSuspense(<TermsPage />), errorElement: <RouteErrorPage /> },
  { path: 'sign-in', element: withSuspense(<SignInPage />), errorElement: <RouteErrorPage /> },
  { path: 'sign-up', element: withSuspense(<SignUpPage />), errorElement: <RouteErrorPage /> },
  {
    path: 'verify-email',
    element: withSuspense(<VerifyEmailPage />),
    errorElement: <RouteErrorPage />,
  },
  {
    path: 'forgot-password',
    element: withSuspense(<ForgotPasswordPage />),
    errorElement: <RouteErrorPage />,
  },
  {
    path: 'reset-password',
    element: withSuspense(<ResetPasswordPage />),
    errorElement: <RouteErrorPage />,
  },
  {
    path: 'invitations/accept',
    element: withSuspense(<AcceptInvitationPage />),
    errorElement: <RouteErrorPage />,
  },
  {
    path: 'dev/test-network/consent',
    element: withSuspense(<TestNetworkConsentPage />),
    errorElement: <RouteErrorPage />,
  },

  // Isolated Platform Operator Master Control Panel.
  {
    path: 'admin',
    element: <RequireAuth>{withSuspense(<AdminPage />)}</RequireAuth>,
    errorElement: <RouteErrorPage />,
  },

  // Everything else requires a signed-in user and an active workspace.
  {
    element: (
      <RequireAuth>
        <AppShell />
      </RequireAuth>
    ),
    errorElement: <RouteErrorPage />,
    children: [
      {
        errorElement: <RouteErrorPage />,
        children: [
          { path: 'home', element: withSuspense(<HomePage />) },
          { path: 'team', element: withSuspense(<TeamPage />) },
          { path: 'brands', element: withSuspense(<BrandsPage />) },
          { path: 'brands/:brandId', element: withSuspense(<BrandDetailPage />) },
          { path: 'library', element: withSuspense(<LibraryPage />) },
          { path: 'content/new', element: withSuspense(<ComposerPage />) },
          { path: 'content/:contentId', element: withSuspense(<ComposerPage />) },
          { path: 'calendar', element: withSuspense(<CalendarPage />) },
          { path: 'social-hub', element: withSuspense(<SocialHubPage />) },
          { path: 'discover', element: withSuspense(<DiscoverPage />) },
          { path: 'ai-studio', element: withSuspense(<AiStudioPage />) },
          { path: 'inbox', element: withSuspense(<InboxPage />) },
          { path: 'analytics', element: withSuspense(<AnalyticsPage />) },
          { path: 'automation', element: withSuspense(<AutomationPage />) },
          { path: 'billing', element: withSuspense(<BillingPage />) },
          { path: 'billing/checkout/:sessionId', element: withSuspense(<SimulatedCheckoutPage />) },
          { path: 'clients', element: withSuspense(<AgencyPage />) },
          { path: 'ugc-studio', element: withSuspense(<UgcStudioPage />) },
          { path: 'whatsapp', element: withSuspense(<WhatsAppPage />) },
          { path: 'websites', element: withSuspense(<WebsitesPage />) },
          { path: 'local-presence', element: withSuspense(<LocalPresencePage />) },
          { path: 'reviews', element: withSuspense(<ReviewsPage />) },
          { path: 'growth', element: withSuspense(<GrowthPage />) },
          { path: 'crm', element: withSuspense(<CrmPage />) },
          { path: 'advertising', element: withSuspense(<AdvertisingPage />) },
          { path: 'advertising/builder', element: withSuspense(<UnifiedBuilderPage />) },
          { path: 'advertising/creatives', element: withSuspense(<CreativeStudioPage />) },
          { path: 'advertising/audiences', element: withSuspense(<AudiencesPage />) },
          { path: 'advertising/tracking', element: withSuspense(<ConversionTrackingPage />) },
          { path: 'advertising/leads', element: withSuspense(<AdLeadsPage />) },
          { path: 'advertising/automation', element: withSuspense(<AutomationRulesPage />) },
          {
            path: 'advertising/meta',
            element: withSuspense(<PlatformWorkspacePage provider="meta" />),
          },
          {
            path: 'advertising/google',
            element: withSuspense(<PlatformWorkspacePage provider="google" />),
          },
          {
            path: 'advertising/tiktok',
            element: withSuspense(<PlatformWorkspacePage provider="tiktok" />),
          },
          {
            path: 'advertising/linkedin',
            element: withSuspense(<PlatformWorkspacePage provider="linkedin" />),
          },
          { path: 'websites/:projectId', element: withSuspense(<SitePage />) },
          { path: 'ugc-studio/campaigns/:campaignId', element: withSuspense(<CampaignPage />) },
          {
            path: 'ugc-studio/deliverables/:deliverableId',
            element: withSuspense(<DeliverablePage />),
          },
          { path: 'automation/new', element: withSuspense(<WorkflowEditorPage />) },
          { path: 'automation/:workflowId', element: withSuspense(<WorkflowEditorPage />) },
          { path: 'notifications', element: withSuspense(<NotificationsPage />) },
          { path: 'settings', element: withSuspense(<SettingsPage />) },
          ...allModules
            .filter((module) => module.plannedStage !== null)
            .map((module) => ({
              path: module.path.slice(1),
              element: withSuspense(<ModulePlaceholderPage module={module} />),
            })),
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
]
